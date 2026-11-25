<?php
/**
 * MK Net Enterprise Zero-Trust Image Upload Hardener
 *
 * Enforces:
 * - Server-side upload error inspection
 * - Strict byte-size capping (default 5MB)
 * - Strict extension allowlist (JPG, PNG, WEBP only; SVG strictly blocked)
 * - finfo binary MIME inspection
 * - MIME <-> extension cross-consistency verification
 * - getimagesize() binary decode verification & dimension bounds check
 * - Anti-polyglot scanning (checks for <?php, <?=, <script, <svg in byte stream)
 * - Cryptographically random filename generation
 * - Path traversal prevention
 * - Optional GD re-encoding when GD is loaded
 */

class ImageUpload {
    public const MAX_BYTES = 5242880; // 5MB
    public const MAX_DIMENSION = 6000; // 6000px max width/height
    public const MAX_PIXELS = 25000000; // 25 Megapixels max decompression limit

    public const ALLOWED_EXTS = ['jpg', 'jpeg', 'png', 'webp'];
    public const MIME_MAP = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png'  => ['png'],
        'image/webp' => ['webp'],
    ];
    public const IMAGETYPE_MAP = [
        'image/jpeg' => IMAGETYPE_JPEG,
        'image/png'  => IMAGETYPE_PNG,
        'image/webp' => IMAGETYPE_WEBP,
    ];

    /**
     * Process and validate an uploaded file
     *
     * @param array $file The $_FILES['fieldname'] array
     * @param string $targetDir Absolute filesystem directory
     * @param string $webPrefix Relative or absolute web path prefix for DB storage
     * @return array ['success' => bool, 'path' => string|null, 'error' => string|null]
     */
    public static function process(array $file, string $targetDir, string $webPrefix = '/uploads/'): array {
        // 1. Upload error validation
        $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($err !== UPLOAD_ERR_OK) {
            $errMessages = [
                UPLOAD_ERR_INI_SIZE   => 'File exceeds server maximum size.',
                UPLOAD_ERR_FORM_SIZE  => 'File exceeds form maximum size.',
                UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded.',
                UPLOAD_ERR_NO_FILE    => 'No file was uploaded.',
                UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary upload directory.',
                UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
                UPLOAD_ERR_EXTENSION  => 'A PHP extension stopped the file upload.',
            ];
            return ['success' => false, 'error' => $errMessages[$err] ?? 'Upload failed with error code ' . $err];
        }

        // 2. File size verification
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > self::MAX_BYTES) {
            return ['success' => false, 'error' => 'File size exceeds maximum allowed 5MB limit or is empty.'];
        }

        $tmpPath = (string)($file['tmp_name'] ?? '');
        if ($tmpPath === '' || str_contains($tmpPath, '://') || !is_file($tmpPath)) {
            return ['success' => false, 'error' => 'Security denial: Invalid temporary upload path.'];
        }
        if (PHP_SAPI !== 'cli' && !is_uploaded_file($tmpPath)) {
            return ['success' => false, 'error' => 'Security denial: Invalid uploaded temporary file.'];
        }

        // 3. Extension allowlist (Reject SVG, HTML, PHP, EXE, etc.)
        $origName = (string)($file['name'] ?? '');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOWED_EXTS, true)) {
            return ['success' => false, 'error' => 'Invalid file extension. Only JPG, PNG, and WEBP images are permitted. SVG and active content are prohibited.'];
        }

        // 4. Server-side binary MIME detection via finfo
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo ? finfo_file($finfo, $tmpPath) : mime_content_type($tmpPath);
        if ($finfo) {
            finfo_close($finfo);
        }

        if (!array_key_exists($detectedMime, self::MIME_MAP)) {
            return ['success' => false, 'error' => "Invalid image MIME type ($detectedMime). Allowed: JPEG, PNG, WEBP."];
        }

        // 5. Cross-check extension against detected binary MIME
        if (!in_array($ext, self::MIME_MAP[$detectedMime], true)) {
            return ['success' => false, 'error' => "Extension mismatch: File extension .$ext does not match binary format ($detectedMime)."];
        }

        // 6. Image decode verification via getimagesize()
        $imgInfo = @getimagesize($tmpPath);
        if ($imgInfo === false) {
            return ['success' => false, 'error' => 'Corrupt or malformed image data. Could not decode image header.'];
        }

        [$width, $height, $imageType] = $imgInfo;
        if ($width <= 0 || $height <= 0) {
            return ['success' => false, 'error' => 'Invalid image dimensions (zero or negative width/height).'];
        }

        if ($imageType !== (self::IMAGETYPE_MAP[$detectedMime] ?? -1)) {
            return ['success' => false, 'error' => 'Image format header mismatch against detected MIME type.'];
        }

        if ($width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION || ($width * $height) > self::MAX_PIXELS) {
            return ['success' => false, 'error' => 'Image dimensions or pixel count exceed maximum allowed limits (6000x6000 / 25MP).'];
        }

        // 7. Anti-polyglot inspection: scan entire binary payload for embedded scripts
        $rawBytes = @file_get_contents($tmpPath);
        if ($rawBytes === false) {
            return ['success' => false, 'error' => 'Could not read uploaded temporary file for inspection.'];
        }

        $dangerousSignatures = [
            '<?php', '<?=', '<script', '<svg', 'javascript:', 'data:text/html',
            'base64_decode', 'eval(', 'system(', 'passthru(', 'shell_exec('
        ];
        $lowerBytes = strtolower($rawBytes);
        foreach ($dangerousSignatures as $sig) {
            if (strpos($lowerBytes, $sig) !== false) {
                return ['success' => false, 'error' => 'Security denial: Potentially malicious script signature detected inside image payload.'];
            }
        }

        // 8. Generate cryptographically random filename (ignore client path/filename completely)
        $canonicalExt = ($ext === 'jpeg') ? 'jpg' : $ext;
        $safeFileName = time() . '_' . bin2hex(random_bytes(16)) . '.' . $canonicalExt;

        // Ensure directory exists & prevent directory traversal
        if (str_contains($targetDir, '..')) {
            return ['success' => false, 'error' => 'Security denial: Path traversal in target directory.'];
        }
        if (!is_dir($targetDir)) {
            if (!@mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
                return ['success' => false, 'error' => 'Failed to create destination upload directory.'];
            }
        }

        $destPath = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $safeFileName;

        // 9. Mandatory GD Decode & Re-encode when GD is available (strips EXIF & embedded polyglots)
        $reEncoded = false;
        if (extension_loaded('gd')) {
            $img = false;
            try {
                if ($canonicalExt === 'jpg' && function_exists('imagecreatefromjpeg')) {
                    $img = @imagecreatefromjpeg($tmpPath);
                    if ($img !== false) {
                        $reEncoded = imagejpeg($img, $destPath, 90);
                    }
                } elseif ($canonicalExt === 'png' && function_exists('imagecreatefrompng')) {
                    $img = @imagecreatefrompng($tmpPath);
                    if ($img !== false) {
                        if (!imageistruecolor($img) && function_exists('imagepalettetotruecolor')) {
                            @imagepalettetotruecolor($img);
                        }
                        imagealphablending($img, false);
                        imagesavealpha($img, true);
                        $reEncoded = imagepng($img, $destPath, 8);
                    }
                } elseif ($canonicalExt === 'webp' && function_exists('imagecreatefromwebp') && function_exists('imagewebp')) {
                    $img = @imagecreatefromwebp($tmpPath);
                    if ($img !== false) {
                        if (!imageistruecolor($img) && function_exists('imagepalettetotruecolor')) {
                            @imagepalettetotruecolor($img);
                        }
                        imagealphablending($img, false);
                        imagesavealpha($img, true);
                        $reEncoded = imagewebp($img, $destPath, 90);
                    }
                }
            } catch (Throwable $e) {
                $reEncoded = false;
            } finally {
                if ($img !== false && (is_object($img) || is_resource($img))) {
                    imagedestroy($img);
                }
            }

            if (!$reEncoded) {
                if (is_file($destPath)) @unlink($destPath);
                return ['success' => false, 'error' => 'Corrupt or unreadable image stream rejected during pixel decode.'];
            }
        } else {
            $moved = (PHP_SAPI === 'cli') ? @copy($tmpPath, $destPath) : move_uploaded_file($tmpPath, $destPath);
            if (!$moved) {
                if (is_file($destPath)) @unlink($destPath);
                return ['success' => false, 'error' => 'Failed to move uploaded file to destination path.'];
            }
        }

        @chmod($destPath, 0644);

        $webPath = rtrim($webPrefix, '/') . '/' . $safeFileName;
        return [
            'success'  => true,
            'path'     => $webPath,
            'fileName' => $safeFileName,
            'error'    => null,
        ];
    }
}
