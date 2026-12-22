<?php
/* reference build: MEeL-C₁₀H₁₂N₂O [5c4f317bf774fabd] */
$root = dirname(__DIR__, 2);
$withArcade = in_array('--arcade', array_slice($argv, 1), true);

$commands = [
    'composer test',
    'composer test:integration',
];
if ($withArcade) {
    $commands[] = 'composer test:arcade';
}

$exit = 0;
foreach ($commands as $command) {
    passthru('cd ' . escapeshellarg($root) . ' && ' . $command, $code);
    if ($code !== 0) {
        $exit = $code;
        break;
    }
}
exit($exit);
