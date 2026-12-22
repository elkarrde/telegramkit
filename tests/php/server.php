<?php
// SPDX-License-Identifier: MPL-2.0
// /site: a webhook. Anything else: Telegram, giving the answers in WORK/answers in turn and noting each call.
declare(strict_types=1);

require __DIR__ . '/../../vendor/autoload.php';

$work = (string)getenv('TELEGRAMKIT_WORK');
if ($_SERVER['REQUEST_URI'] === '/site') {
    $update = TelegramKit\Webhook::receive((string)file_get_contents("$work/secret"));
    echo json_encode($update?->text);
    return;
}
$calls = is_file("$work/calls") ? (array)json_decode((string)file_get_contents("$work/calls"), true) : [];
$answer = json_decode((string)file_get_contents("$work/answers"), true)[count($calls)] ?? ['status' => 500, 'body' => 'one call too many'];
$calls[] = ['path' => $_SERVER['REQUEST_URI'], 'type' => $_SERVER['HTTP_CONTENT_TYPE'] ?? null, 'body' => file_get_contents('php://input')];
file_put_contents("$work/calls", json_encode($calls));
http_response_code($answer['status']);
if (isset($answer['location'])) header('Location: ' . $answer['location']);
echo is_string($answer['body']) ? $answer['body'] : json_encode($answer['body']);
