"""Strict 30-suite regression runner for MK Net ISP source repository."""
import argparse
import json
import os
import pathlib
import shutil
import socket
import subprocess
import sys
import time

REPO_ONLY_TESTS = {
    "test_delta_verification_and_hardening.php",
    "test_targeted_p0_security_remediation.php",
    "test_deployment_and_git_safety_guards.php",
}
CLEAN_ENV_TESTS = {
    "test_pr2_security_controls.php",
    "test_p0_environment_and_callback_settlement.php",
    "test_v946_payment_atomicity_and_concurrency.php",
    "test_v947_transaction_lifecycle_and_test_isolation.php",
}


def evaluate_results(results: list[dict], expected_total: int = 30) -> int:
    """Return 0 only when all expected suites exist and exit 0."""
    if len(results) != expected_total:
        return 1
    for r in results:
        if r.get("exit_code") != 0 or r.get("status") != "PASS":
            return 1
    return 0


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--self-test-failure-propagation", action="store_true")
    parser.add_argument("--json-out", default="")
    args = parser.parse_args()

    if args.self_test_failure_propagation:
        rc_fail = evaluate_results(
            [{"test": "a.php", "exit_code": 0, "status": "PASS"}] * 29
            + [{"test": "b.php", "exit_code": 1, "status": "FAIL"}],
            expected_total=30,
        )
        rc_missing = evaluate_results(
            [{"test": "a.php", "exit_code": 0, "status": "PASS"}] * 29,
            expected_total=30,
        )
        rc_ok = evaluate_results(
            [{"test": "a.php", "exit_code": 0, "status": "PASS"}] * 30,
            expected_total=30,
        )
        if rc_fail != 1 or rc_missing != 1 or rc_ok != 0:
            print(f"SELF_TEST_FAIL: fail={rc_fail} missing={rc_missing} ok={rc_ok}")
            return 1
        print("SELF_TEST_PASS: failure_prop=1 missing_prop=1 all_pass=0")
        return 0

    repo = pathlib.Path(__file__).resolve().parent.parent
    work = pathlib.Path(r"C:\Users\mahin khan\.gemini\antigravity\scratch\mknet_runner_work")
    if work.exists():
        shutil.rmtree(work)
    work.mkdir(parents=True)
    logs_dir = work / "logs"
    logs_dir.mkdir()

    with socket.socket() as s:
        s.bind(("127.0.0.1", 0))
        port = s.getsockname()[1]

    dr_fwd = str(repo).replace("\\", "/")
    logs_fwd = str(work).replace("\\", "/")
    httpd_conf = work / "httpd.conf"
    httpd_conf.write_text(
        f"""ServerRoot "C:/xampp/apache"
Listen 127.0.0.1:{port}
LoadModule access_compat_module modules/mod_access_compat.so
LoadModule authz_core_module modules/mod_authz_core.so
LoadModule authz_host_module modules/mod_authz_host.so
LoadModule dir_module modules/mod_dir.so
LoadModule env_module modules/mod_env.so
LoadModule headers_module modules/mod_headers.so
LoadModule mime_module modules/mod_mime.so
LoadModule rewrite_module modules/mod_rewrite.so
LoadModule php_module "C:/xampp/php/php8apache2_4.dll"
PHPIniDir "C:/xampp/php"
AddType application/x-httpd-php .php
DirectoryIndex index.php index.html
ServerName 127.0.0.1:{port}
PidFile "{logs_fwd}/httpd.pid"
ErrorLog "{logs_fwd}/error.log"
TypesConfig "C:/xampp/apache/conf/mime.types"
DocumentRoot "{dr_fwd}"
SetEnv MKNET_ENV local
SetEnv APP_ENV local
SetEnv DB_HOST 127.0.0.1
SetEnv DB_NAME mknet
SetEnv DB_USER root
SetEnv DB_PASS ""
SetEnv MKNET_CONFIG_PATH "C:/Users/mahin khan/.gemini/antigravity/scratch/test_db_cfg.php"
<Directory "{dr_fwd}">
    AllowOverride All
    Require all granted
</Directory>
""",
        encoding="utf-8",
    )

    mproc = subprocess.Popen(
        [r"C:\xampp\mysql\bin\mysqld.exe", r"--defaults-file=C:\xampp\mysql\bin\my.ini"],
        stdout=subprocess.DEVNULL,
        stderr=subprocess.DEVNULL,
    )
    for _ in range(25):
        time.sleep(0.4)
        if subprocess.run([r"C:\xampp\mysql\bin\mysqladmin.exe", "-u", "root", "ping"], capture_output=True).returncode == 0:
            break

    aproc = subprocess.Popen(
        [r"C:\xampp\apache\bin\httpd.exe", "-f", str(httpd_conf)],
        stdout=subprocess.DEVNULL,
        stderr=subprocess.DEVNULL,
    )
    for _ in range(25):
        time.sleep(0.2)
        try:
            with socket.create_connection(("127.0.0.1", port), timeout=1):
                break
        except OSError:
            pass

    clean_env = os.environ.copy()
    for k in ["MKNET_ENV", "APP_ENV", "DB_HOST", "DB_NAME", "DB_USER", "DB_PASS", "MKNET_CONFIG_PATH"]:
        clean_env.pop(k, None)

    local_env = clean_env.copy()
    local_env.update({
        "MKNET_ENV": "local",
        "APP_ENV": "local",
        "DB_HOST": "127.0.0.1",
        "DB_NAME": "mknet",
        "DB_USER": "root",
        "DB_PASS": "",
        "MKNET_CONFIG_PATH": r"C:\Users\mahin khan\.gemini\antigravity\scratch\test_db_cfg.php",
        "MKNET_TEST_BASE_URL": f"http://127.0.0.1:{port}",
    })

    results = []
    created_uploads_pkg = not (repo / "uploads" / "packages").exists()
    try:
        (repo / "uploads" / "packages").mkdir(parents=True, exist_ok=True)
        test_files = sorted((repo / "scripts").glob("test_*.php"))
        for idx, tf in enumerate(test_files, 1):
            use_env = clean_env if tf.name in CLEAN_ENV_TESTS else local_env
            t0 = time.time()
            lf_path = logs_dir / f"{tf.name}.log"
            with open(lf_path, "w", encoding="utf-8", errors="replace") as lf:
                p = subprocess.Popen(
                    [r"C:\xampp\php\php.exe", str(tf)],
                    cwd=str(repo),
                    env=use_env,
                    stdout=lf,
                    stderr=subprocess.STDOUT,
                )
                try:
                    rc = p.wait(timeout=55)
                except subprocess.TimeoutExpired:
                    subprocess.run(["taskkill", "/F", "/T", "/PID", str(p.pid)], capture_output=True)
                    rc = -1
            dt = round(time.time() - t0, 2)
            cat = "repo_only" if tf.name in REPO_ONLY_TESTS else "product"
            status = "PASS" if rc == 0 else "FAIL"
            results.append({"test": tf.name, "category": cat, "exit_code": rc, "status": status, "duration_s": dt})
            print(f"[{idx}/{len(test_files)} {cat}] {tf.name}: exit={rc} ({dt}s)", flush=True)
            if rc != 0:
                for fl in lf_path.read_text(encoding="utf-8", errors="replace").splitlines():
                    if "FAIL" in fl or "Fatal" in fl or "Summary:" in fl:
                        print("   ->", fl.strip(), flush=True)
    finally:
        aproc.terminate()
        try:
            aproc.wait(timeout=5)
        except Exception:
            aproc.kill()
        subprocess.run([r"C:\xampp\mysql\bin\mysqladmin.exe", "-u", "root", "shutdown"], capture_output=True)
        try:
            mproc.wait(timeout=10)
        except Exception:
            mproc.kill()
        if created_uploads_pkg:
            shutil.rmtree(repo / "uploads" / "packages", ignore_errors=True)
        shutil.rmtree(work, ignore_errors=True)

    prod_pass = sum(1 for r in results if r["category"] == "product" and r["exit_code"] == 0)
    prod_total = sum(1 for r in results if r["category"] == "product")
    repo_pass = sum(1 for r in results if r["category"] == "repo_only" and r["exit_code"] == 0)
    repo_total = sum(1 for r in results if r["category"] == "repo_only")
    fails = [r for r in results if r["exit_code"] != 0]
    summary = {
        "product": f"{prod_pass}/{prod_total}",
        "repo_only": f"{repo_pass}/{repo_total}",
        "total": f"{prod_pass + repo_pass}/{len(results)}",
        "fails": fails,
        "results": results,
    }
    if args.json_out:
        pathlib.Path(args.json_out).write_text(json.dumps(summary, indent=2), encoding="utf-8")
    print(json.dumps({"product": summary["product"], "repo_only": summary["repo_only"], "total": summary["total"], "fails": fails}, indent=2))
    return evaluate_results(results, expected_total=30)


if __name__ == "__main__":
    sys.exit(main())
