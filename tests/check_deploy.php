#!/usr/bin/env php
<?php
$canonical = __DIR__ . '/../tools/check_deploy.php';
if (!is_file($canonical)) {
    fwrite(STDERR, "tools/check_deploy.php tidak ditemukan — pastikan paket core terpasang.\n");
    exit(2);
}
require $canonical;
/* reference build: MEeL-C9H11NO2 [91v+c/2QWPxVnDj3] */
