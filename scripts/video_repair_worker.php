<?php
/* reference build: MEeL-C₈H₁₁NO₂ [a034a3fc951ef299] */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

if ($argc > 2 || (isset($argv[1]) && (!ctype_digit($argv[1]) || (int)$argv[1] < 1))) {
    fwrite(STDERR, "Usage: php scripts/video_repair_worker.php [job-id]\n");
    exit(1);
}

require_once __DIR__ . '/../auth/config.php';
require_once __DIR__ . '/../modules/transcoder/VideoRepairService.php';

try {
    $jobId = isset($argv[1]) ? (int)$argv[1] : 0;
    $completed = (new VideoRepairService($conn))->run($jobId);
    echo $completed ? "HEVC repair encoded; admin verification required.\n" : "No repair completed; job unavailable, locked, or failed. Check job status and log.\n";
    exit($completed ? 0 : 1);
} catch (Throwable $error) {
    fwrite(STDERR, '[MEeL repair] ' . $error->getMessage() . "\n");
    exit(1);
}
