<?php
// SPDX-License-Identifier: MPL-2.0
// Starts a stand-in for Telegram's servers and for a site (server.php). Run through check.sh.
declare(strict_types=1);

require __DIR__ . '/../../vendor/autoload.php';

const PORT = 8101;
define('WORK', sys_get_temp_dir() . '/telegramkit-' . getmypid());
mkdir(WORK, 0700);
putenv('TELEGRAMKIT_WORK=' . WORK);

$log = ['file', WORK . '/server.log', 'a'];
$server = proc_open([PHP_BINARY, '-d', 'opcache.enable=0', '-d', 'display_errors=0', '-S', '127.0.0.1:' . PORT, __DIR__ . '/server.php'],
    [['file', '/dev/null', 'r'], $log, $log], $pipes);
for ($i = 0; $i < 100 && !@fsockopen('127.0.0.1', PORT); $i++) usleep(20000);
register_shutdown_function(function () use ($server) {
    if (is_resource($server)) proc_terminate($server);
    exec('rm -rf ' . escapeshellarg(WORK));
});

require __DIR__ . '/KitTestCase.php';
