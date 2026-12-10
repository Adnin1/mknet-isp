"""Strict 31-suite regression runner for MK Net ISP source repository."""
import argparse
import json
import os
import pathlib
import re
import shutil
import socket
import subprocess
import sys
import tempfile
import time

EXPECTED_PRODUCT_TESTS = frozenset({
    "test_admin_credential_security_boundary.php",
    "test_admin_invoices_settlement.php",
    "test_admin_operations_suite.php",
    "test_admin_package_crud_and_pricing.php",
    "test_argon2id_boundary.php",
    "test_base_url.php",
    "test_chatbot_queries.php",
    "test_customer_lifecycle_and_campaigns.php",
    "test_mariadb_rate_limit_and_concurrency.php",
    "test_master_qa_and_reliability.php",
    "test_migration_concurrency_and_locks.php",
    "test_mikrotik_provisioning.php",
    "test_mysql.php",
    "test_p0_environment_and_callback_settlement.php",
    "test_pr2_security_controls.php",
    "test_rate_limiter.php",
    "test_recurring_payments.php",
    "test_selfcare_super_portal.php",
    "test_sqlite_guard_safety.php",
    "test_tax_engine_and_sd_breakdown.php",
    "test_v942_payment_concurrency_and_evidence.php",
    "test_v944_isolated_verification.php",
    "test_v945_payment_atomicity.php",
    "test_v946_payment_atomicity_and_concurrency.php",
    "test_v947_transaction_lifecycle_and_test_isolation.php",
    "test_v948_durable_notification_outbox.php",
    "test_v949_outbox_dedup_and_delivery_lifecycle.php",
    "test_whatsapp_webhook.php",
})

EXPECTED_REPO_ONLY_TESTS = frozenset({
    "test_delta_verification_and_hardening.php",
    "test_deployment_and_git_safety_guards.php",
    "test_targeted_p0_security_remediation.php",
})

EXPECTED_ALL_TESTS = EXPECTED_PRODUCT_TESTS | EXPECTED_REPO_ONLY_TESTS

CLEAN_ENV_TESTS = frozenset({
    "test_pr2_security_controls.php",
    "test_p0_environment_and_callback_settlement.php",
    "test_v946_payment_atomicity_and_concurrency.php",
    "test_v947_transaction_lifecycle_and_test_isolation.php",
})

SKIP_LINE_RE = re.compile(r"(?im)^(?:\s*(?:\[SKIP(?:PED)?\]|SKIP(?:PED)?\s*:))")


def detect_skip_in_log(log_text: str) -> bool:
    """Return True if suite output contains a mandatory skip marker."""
    return bool(SKIP_LINE_RE.search(log_text))


def run_suite_subprocess(
    cmd: list[str],
    cwd: str | pathlib.Path,
    env: dict[str, str],
    log_path: pathlib.Path,
    timeout_s: float = 55.0,
) -> tuple[int, str, float]:
    """Execute one suite with file-backed output capture and strict error/timeout handling."""
    t0 = time.time()
    rc = -1
    status = "FAIL"
    try:
        with open(log_path, "w", encoding="utf-8", errors="replace") as lf:
            proc = subprocess.Popen(
                cmd,
                cwd=str(cwd),
                env=env,
                stdout=lf,
                stderr=subprocess.STDOUT,
            )
            try:
                rc = proc.wait(timeout=timeout_s)
            except subprocess.TimeoutExpired:
                if os.name == "nt":
                    subprocess.run(["taskkill", "/F", "/T", "/PID", str(proc.pid)], capture_output=True)
                else:
                    proc.kill()
                try:
                    proc.wait(timeout=5)
                except Exception:
                    pass
                return -1, "TIMEOUT", round(time.time() - t0, 2)
    except Exception:
        return -2, "ERROR", round(time.time() - t0, 2)

    dt = round(time.time() - t0, 2)
    if rc == 0:
        log_text = log_path.read_text(encoding="utf-8", errors="replace")
        if detect_skip_in_log(log_text):
            return 1, "SKIPPED", dt
        status = "PASS"
    return rc, status, dt


def evaluate_results(
    results: list[dict],
    expected_product: frozenset[str] = EXPECTED_PRODUCT_TESTS,
    expected_repo: frozenset[str] = EXPECTED_REPO_ONLY_TESTS,
) -> tuple[int, list[str]]:
    """Return (0, []) only when exact expected inventory passes with zero duplicates/missing/unexpected/skips."""
    errors: list[str] = []
    if not isinstance(results, list):
        return 1, ["results is not a list"]
    expected_all = expected_product | expected_repo
    seen: set[str] = set()
    duplicates: list[str] = []

    for idx, r in enumerate(results):
        if not isinstance(r, dict):
            errors.append(f"malformed_record[{idx}]")
            continue
        name = r.get("test")
        exit_code = r.get("exit_code")
        status = r.get("status")
        if not isinstance(name, str) or not name:
            errors.append(f"missing_test_name[{idx}]")
            continue
        if name in seen:
            duplicates.append(name)
        seen.add(name)
        if type(exit_code) is not int or exit_code != 0 or status != "PASS":
            errors.append(f"suite_failed:{name}:exit={exit_code}:status={status}")

    if duplicates:
        errors.append(f"duplicate_tests:{sorted(set(duplicates))}")
    missing = sorted(expected_all - seen)
    if missing:
        errors.append(f"missing_tests:{missing}")
    unexpected = sorted(seen - expected_all)
    if unexpected:
        errors.append(f"unexpected_tests:{unexpected}")

    return (0 if not errors else 1), errors


def evaluate_result_file(
    json_path: pathlib.Path,
    expected_product: frozenset[str] = EXPECTED_PRODUCT_TESTS,
    expected_repo: frozenset[str] = EXPECTED_REPO_ONLY_TESTS,
) -> tuple[int, list[str]]:
    """Parse and validate a saved JSON summary file."""
    try:
        data = json.loads(json_path.read_text(encoding="utf-8"))
    except Exception as exc:
        return 1, [f"malformed_json:{type(exc).__name__}"]
    if not isinstance(data, dict) or "results" not in data:
        return 1, ["missing_results_key"]
    return evaluate_results(data["results"], expected_product, expected_repo)


def run_self_tests() -> int:
    """Exercise all 12 required runner integrity and failure-propagation checks."""
    all_pass_records = [
        {"test": n, "category": ("repo_only" if n in EXPECTED_REPO_ONLY_TESTS else "product"), "exit_code": 0, "status": "PASS"}
        for n in sorted(EXPECTED_ALL_TESTS)
    ]

    # 1. All 30 exact tests pass
    rc1, e1 = evaluate_results(all_pass_records)
    assert rc1 == 0 and not e1, f"case1 failed: {e1}"

    # 2. One product test fails
    one_prod_fail = [dict(r) for r in all_pass_records]
    for r in one_prod_fail:
        if r["category"] == "product":
            r["exit_code"] = 1
            r["status"] = "FAIL"
            break
    rc2, _ = evaluate_results(one_prod_fail)
    assert rc2 == 1, "case2 failed"

    # 3. One repo-only test fails
    one_repo_fail = [dict(r) for r in all_pass_records]
    for r in one_repo_fail:
        if r["category"] == "repo_only":
            r["exit_code"] = 1
            r["status"] = "FAIL"
            break
    rc3, _ = evaluate_results(one_repo_fail)
    assert rc3 == 1, "case3 failed"

    # 4. One test is missing
    rc4, _ = evaluate_results(all_pass_records[:-1])
    assert rc4 == 1, "case4 failed"

    # 5. One test appears twice (even if total == len(EXPECTED_ALL_TESTS))
    dup_records = all_pass_records[:-1] + [dict(all_pass_records[0])]
    assert len(dup_records) == len(EXPECTED_ALL_TESTS)
    rc5, _ = evaluate_results(dup_records)
    assert rc5 == 1, "case5 failed"

    # 6. An unexpected test appears
    rc6, _ = evaluate_results(all_pass_records + [{"test": "test_unexpected_extra.php", "exit_code": 0, "status": "PASS"}])
    assert rc6 == 1, "case6 failed"

    # 7. A mandatory test is skipped (status=SKIP + real subprocess SKIP output)
    skip_records = [dict(r) for r in all_pass_records]
    skip_records[0]["status"] = "SKIP"
    rc7a, _ = evaluate_results(skip_records)
    assert rc7a == 1, "case7a failed"

    tmp_dir = pathlib.Path(tempfile.mkdtemp(prefix="mknet_runner_st_"))
    try:
        rc7b, st7b, _ = run_suite_subprocess(
            [sys.executable, "-c", "print('SKIP: mandatory check skipped')"],
            tmp_dir, os.environ.copy(), tmp_dir / "skip.log", timeout_s=5.0,
        )
        assert rc7b != 0 and st7b == "SKIPPED", f"case7b failed: rc={rc7b}, st={st7b}"

        # 8. A test times out
        rc8, st8, _ = run_suite_subprocess(
            [sys.executable, "-c", "import time; time.sleep(5)"],
            tmp_dir, os.environ.copy(), tmp_dir / "timeout.log", timeout_s=0.3,
        )
        assert rc8 != 0 and st8 == "TIMEOUT", f"case8 failed: rc={rc8}, st={st8}"

        # 9. A process cannot launch
        rc9, st9, _ = run_suite_subprocess(
            [str(tmp_dir / "nonexistent_binary_12345.exe")],
            tmp_dir, os.environ.copy(), tmp_dir / "nolaunch.log", timeout_s=5.0,
        )
        assert rc9 != 0 and st9 == "ERROR", f"case9 failed: rc={rc9}, st={st9}"

        # 10. A subprocess raises an exception
        rc10, st10, _ = run_suite_subprocess(
            [sys.executable, "-c", "raise RuntimeError('boom')"],
            tmp_dir, os.environ.copy(), tmp_dir / "exc.log", timeout_s=5.0,
        )
        assert rc10 != 0 and st10 == "FAIL", f"case10 failed: rc={rc10}, st={st10}"

        # 11. Output contains a large amount of data (>2MB without deadlock)
        large_log = tmp_dir / "large.log"
        rc11, st11, _ = run_suite_subprocess(
            [sys.executable, "-c", "import sys; sys.stdout.write('A' * 2500000); sys.stderr.write('B' * 500000)"],
            tmp_dir, os.environ.copy(), large_log, timeout_s=10.0,
        )
        assert rc11 == 0 and st11 == "PASS" and large_log.stat().st_size >= 3000000, f"case11 failed: rc={rc11}, st={st11}"

        # 12. The result file is malformed
        bad_json = tmp_dir / "bad.json"
        bad_json.write_text("{not_valid_json", encoding="utf-8")
        rc12, _ = evaluate_result_file(bad_json)
        assert rc12 == 1, "case12 failed"
    finally:
        shutil.rmtree(tmp_dir, ignore_errors=True)

    print("SELF_TEST_PASS: all_12_checks=PASS failure_prop=1 missing_prop=1 dup_prop=1 unexpected_prop=1 skip_prop=1 timeout_prop=1 launch_err_prop=1 exc_prop=1 large_output_ok=1 malformed_json_prop=1 all_pass=0")
    return 0


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--self-test-failure-propagation", action="store_true")
    parser.add_argument("--self-test", action="store_true")
    parser.add_argument("--json-out", default="")
    args = parser.parse_args()

    if args.self_test_failure_propagation or args.self_test:
        return run_self_tests()

    repo = pathlib.Path(__file__).resolve().parent.parent
    work = pathlib.Path(tempfile.mkdtemp(prefix="mknet_runner_work_"))
    logs_dir = work / "logs"
    logs_dir.mkdir()

    php_bin = shutil.which("php") or r"C:\xampp\php\php.exe"
    db_host = os.environ.get("DB_HOST", "127.0.0.1")
    db_name = os.environ.get("DB_NAME", "mknet")
    db_user = os.environ.get("DB_USER", "root")
    db_pass = os.environ.get("DB_PASS", "")

    test_cfg_path = work / "test_db_cfg.php"
    test_cfg_path.write_text(
        "<?php\nreturn [\n"
        f"    'host' => {json.dumps(db_host)},\n"
        f"    'name' => {json.dumps(db_name)},\n"
        f"    'user' => {json.dumps(db_user)},\n"
        f"    'pass' => {json.dumps(db_pass)},\n"
        "];\n",
        encoding="utf-8",
    )

    with socket.socket() as s:
        s.bind(("127.0.0.1", 0))
        port = s.getsockname()[1]

    # Check if MariaDB is already running on 127.0.0.1:3306 (e.g. GitHub Actions service)
    mproc = None
    db_already_up = False
    try:
        with socket.create_connection((db_host, 3306), timeout=1):
            db_already_up = True
    except OSError:
        db_already_up = False

    if not db_already_up:
        mysql_install_db = r"C:\xampp\mysql\bin\mysql_install_db.exe"
        mysqld_bin = r"C:\xampp\mysql\bin\mysqld.exe"
        mysqladmin_bin = r"C:\xampp\mysql\bin\mysqladmin.exe"
        if not pathlib.Path(mysqld_bin).exists():
            print(f"ERROR: No MariaDB server on {db_host}:3306 and {mysqld_bin} not found.", file=sys.stderr)
            shutil.rmtree(work, ignore_errors=True)
            return 1
        mysql_data = work / "mysql_data"
        init_res = subprocess.run([mysql_install_db, f"--datadir={mysql_data}"], capture_output=True, text=True)
        if init_res.returncode != 0:
            print(f"ERROR: mysql_install_db failed: {init_res.stderr}", file=sys.stderr)
            shutil.rmtree(work, ignore_errors=True)
            return 1
        mproc = subprocess.Popen(
            [mysqld_bin, f"--datadir={mysql_data}", "--port=3306", "--bind-address=127.0.0.1"],
            stdout=subprocess.DEVNULL,
            stderr=subprocess.DEVNULL,
        )
        for _ in range(30):
            time.sleep(0.4)
            if subprocess.run([mysqladmin_bin, "-h", db_host, "-u", db_user, "ping"], capture_output=True).returncode == 0:
                break

    clean_env = os.environ.copy()
    for k in [
        "MKNET_ENV", "APP_ENV", "DB_HOST", "DB_NAME", "DB_USER", "DB_PASS",
        "MKNET_CONFIG_PATH", "DB_CONFIG_PATH",
        "http_proxy", "https_proxy", "HTTP_PROXY", "HTTPS_PROXY", "all_proxy", "ALL_PROXY",
    ]:
        clean_env.pop(k, None)
    clean_env["NO_PROXY"] = "127.0.0.1,localhost"
    clean_env["no_proxy"] = "127.0.0.1,localhost"

    local_env = clean_env.copy()
    local_env.update({
        "MKNET_ENV": "local",
        "APP_ENV": "local",
        "DB_HOST": db_host,
        "DB_NAME": db_name,
        "DB_USER": db_user,
        "DB_PASS": db_pass,
        "MKNET_CONFIG_PATH": str(test_cfg_path),
        "MKNET_TEST_BASE_URL": f"http://127.0.0.1:{port}",
    })

    httpd_bin = r"C:\xampp\apache\bin\httpd.exe"
    if os.name == "nt" and pathlib.Path(httpd_bin).exists():
        dr_fwd = str(repo).replace("\\", "/")
        logs_fwd = str(work).replace("\\", "/")
        cfg_fwd = str(test_cfg_path).replace("\\", "/")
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
SetEnv DB_HOST {db_host}
SetEnv DB_NAME {db_name}
SetEnv DB_USER {db_user}
SetEnv DB_PASS "{db_pass}"
SetEnv MKNET_CONFIG_PATH "{cfg_fwd}"
<Directory "{dr_fwd}">
    AllowOverride All
    Require all granted
</Directory>
""",
            encoding="utf-8",
        )
        aproc = subprocess.Popen([httpd_bin, "-f", str(httpd_conf)], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    else:
        ci_router = work / "ci_router.php"
        ci_router.write_text(
            "<?php\n"
            "$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';\n"
            "if (preg_match('#^/(\\.env|\\.htaccess|\\.git|config/|migrations/|storage/|includes/|scripts/)#i', $uri) || preg_match('#^/uploads/.*\\.php$#i', $uri)) {\n"
            "    http_response_code(403);\n"
            "    echo '403 Forbidden';\n"
            "    return true;\n"
            "}\n"
            "return false;\n",
            encoding="utf-8",
        )
        aproc = subprocess.Popen([php_bin, "-S", f"127.0.0.1:{port}", "-t", str(repo), str(ci_router)], env=local_env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)

    for _ in range(25):
        time.sleep(0.2)
        try:
            with socket.create_connection(("127.0.0.1", port), timeout=1):
                break
        except OSError:
            pass

    results = []
    created_uploads_pkg = not (repo / "uploads" / "packages").exists()
    try:
        # Deterministic isolated schema & synthetic fixture bootstrap
        boot_res = subprocess.run(
            [php_bin, str(repo / "scripts" / "bootstrap_ci_test_db.php"), "--reset"],
            cwd=str(repo),
            env=local_env,
            capture_output=True,
            text=True,
        )
        if boot_res.returncode != 0:
            print(f"ERROR: bootstrap_ci_test_db.php failed:\n{boot_res.stdout}\n{boot_res.stderr}", file=sys.stderr)
            return 1
        print(boot_res.stdout.strip(), flush=True)

        (repo / "uploads" / "packages").mkdir(parents=True, exist_ok=True)
        test_files = sorted((repo / "scripts").glob("test_*.php"))
        for idx, tf in enumerate(test_files, 1):
            use_env = clean_env if tf.name in CLEAN_ENV_TESTS else local_env
            lf_path = logs_dir / f"{tf.name}.log"
            rc, status, dt = run_suite_subprocess(
                [php_bin, str(tf)],
                repo,
                use_env,
                lf_path,
                timeout_s=55.0,
            )
            cat = "repo_only" if tf.name in EXPECTED_REPO_ONLY_TESTS else "product"
            results.append({"test": tf.name, "category": cat, "exit_code": rc, "status": status, "duration_s": dt})
            print(f"[{idx}/{len(test_files)} {cat}] {tf.name}: exit={rc} status={status} ({dt}s)", flush=True)
            if status != "PASS":
                lines = lf_path.read_text(encoding="utf-8", errors="replace").splitlines()
                matched = [fl.strip() for fl in lines if "FAIL" in fl or "Fatal" in fl or "SKIP" in fl or "Summary:" in fl]
                if not matched:
                    matched = [fl.strip() for fl in lines[-5:] if fl.strip()]
                for m in matched:
                    print("   ->", m, flush=True)
    finally:
        aproc.terminate()
        try:
            aproc.wait(timeout=5)
        except Exception:
            aproc.kill()
        if mproc is not None:
            subprocess.run([r"C:\xampp\mysql\bin\mysqladmin.exe", "-h", db_host, "-u", db_user, "shutdown"], capture_output=True)
            try:
                mproc.wait(timeout=10)
            except Exception:
                mproc.kill()
        if created_uploads_pkg:
            shutil.rmtree(repo / "uploads" / "packages", ignore_errors=True)
        shutil.rmtree(work, ignore_errors=True)

    prod_pass = sum(1 for r in results if r["category"] == "product" and r["status"] == "PASS")
    prod_total = len(EXPECTED_PRODUCT_TESTS)
    repo_pass = sum(1 for r in results if r["category"] == "repo_only" and r["status"] == "PASS")
    repo_total = len(EXPECTED_REPO_ONLY_TESTS)
    eval_rc, eval_errors = evaluate_results(results)
    fails = [r for r in results if r["status"] != "PASS"]
    summary = {
        "product": f"{prod_pass}/{prod_total}",
        "repo_only": f"{repo_pass}/{repo_total}",
        "total": f"{prod_pass + repo_pass}/{len(EXPECTED_ALL_TESTS)}",
        "fails": fails,
        "inventory_errors": eval_errors,
        "results": results,
    }
    if args.json_out:
        pathlib.Path(args.json_out).write_text(json.dumps(summary, indent=2), encoding="utf-8")
    print(json.dumps({
        "product": summary["product"],
        "repo_only": summary["repo_only"],
        "total": summary["total"],
        "fails": fails,
        "inventory_errors": eval_errors,
    }, indent=2))
    return eval_rc


if __name__ == "__main__":
    sys.exit(main())
