<?php
/**
 * Locate an uploaded manuscript file from articles.document_path.
 *
 * author/submit-manuscript.php stores the FULL server path
 * (e.g. /home/.../ojms_manuscripts/abc123.pdf). Older records may hold a
 * path relative to the project root or just the file name, so all three
 * forms are accepted.
 *
 * Returns the real path of the file, or null if it cannot be found inside
 * the manuscript upload directory. Files outside that directory are never returned.
 */
function ojms_resolve_manuscript_path(string $storedPath): ?string
{
    $storedPath = trim($storedPath);
    if ($storedPath === '') {
        return null;
    }

    $projectRoot = dirname(__DIR__);
    $uploadDir   = realpath($projectRoot . '/ojms_manuscripts');
    if ($uploadDir === false) {
        return null;
    }
    $allowedPrefix = rtrim($uploadDir, '/\\') . DIRECTORY_SEPARATOR;

    $candidates = [
        $storedPath,                                                   // full path (current uploads)
        $projectRoot . '/' . ltrim($storedPath, '/\\'),                // relative to the project root
        $uploadDir . DIRECTORY_SEPARATOR . basename($storedPath),      // file name only / moved site
    ];

    foreach ($candidates as $candidate) {
        $real = @realpath($candidate);
        if (
            $real !== false &&
            is_file($real) &&
            strncmp($real, $allowedPrefix, strlen($allowedPrefix)) === 0
        ) {
            return $real;
        }
    }

    return null;
}

/**
 * Send a manuscript file to the browser as a download and stop.
 */
function ojms_send_manuscript_download(string $filePath, ?string $originalFilename): void
{
    $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    $types = [
        'pdf'  => 'application/pdf',
        'doc'  => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    $downloadName = basename(trim((string) $originalFilename));
    if ($downloadName === '' || $downloadName === '.' ) {
        $downloadName = basename($filePath);
    }
    // Keep the header safe: remove quotes and control characters
    $downloadName = preg_replace('/["\\\\\r\n]+/', '', $downloadName);

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('X-Content-Type-Options: nosniff');
    header('Content-Type: ' . ($types[$extension] ?? 'application/octet-stream'));
    header('Content-Disposition: attachment; filename="' . $downloadName . '"');
    header('Content-Length: ' . (string) filesize($filePath));
    header('Cache-Control: private, no-store, max-age=0');

    readfile($filePath);
    exit;
}
