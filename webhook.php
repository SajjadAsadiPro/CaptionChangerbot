<?php
require 'vendor/autoload.php';

use Telegram\Bot\Api;

// توکن و آی‌دی ادمین
require 'config.php';
$telegram = new Api(BOT_TOKEN);
$adminId = ADMIN_ID;

// مسیر فایل تنظیمات
$settingsFile = __DIR__ . '/settings.json';

// لود تنظیمات
$settings = [
    'oldId' => 'oldchannel',
    'newId' => 'newchannel',
    'channelId' => '@your_target_channel',
    'botId' => '@your_second_bot',
    'destination' => 'channel'
];
if (file_exists($settingsFile)) {
    $settings = json_decode(file_get_contents($settingsFile), true);
}

// ذخیره تنظیمات
function saveSettings($settings, $file) {
    file_put_contents($file, json_encode($settings, JSON_PRETTY_PRINT));
}

// تابع جایگزین برای str_starts_with (برای PHP < 8.0)
if (!function_exists('str_starts_with')) {
    function str_starts_with($haystack, $needle) {
        return substr($haystack, 0, strlen($needle)) === $needle;
    }
}

// دریافت آپدیت از تلگرام
$update = json_decode(file_get_contents('php://input'), true);
if (!$update) {
    exit; // فقط webhook
}

// بررسی پیام
if (isset($update['message'])) {
    $message = $update['message'];
    $chatId = $message['chat']['id'];
    if ($chatId != $adminId) exit; // فقط ادمین

    $text = $message['text'] ?? '';

    // مدیریت state
    $stateFile = __DIR__ . '/state.json';
    $states = file_exists($stateFile) ? json_decode(file_get_contents($stateFile), true) : [];
    
    if (isset($states[$chatId])) {
        switch ($states[$chatId]) {
            case 'waiting_old':
                $settings['oldId'] = preg_replace('/[@\/]/', '', $text);
                $telegram->sendMessage(['chat_id' => $chatId, 'text' => "آی‌دی قدیمی ست شد: {$settings['oldId']}"]);
                saveSettings($settings, $settingsFile);
                unset($states[$chatId]);
                break;
            case 'waiting_new':
                $settings['newId'] = preg_replace('/[@\/]/', '', $text);
                $telegram->sendMessage(['chat_id' => $chatId, 'text' => "آی‌دی جدید ست شد: {$settings['newId']}"]);
                saveSettings($settings, $settingsFile);
                unset($states[$chatId]);
                break;
            case 'waiting_channel':
                $settings['channelId'] = str_starts_with($text, '@') ? $text : "@$text";
                $telegram->sendMessage(['chat_id' => $chatId, 'text' => "کانال مقصد ست شد: {$settings['channelId']}"]);
                saveSettings($settings, $settingsFile);
                unset($states[$chatId]);
                break;
            case 'waiting_bot':
                $settings['botId'] = str_starts_with($text, '@') ? $text : "@$text";
                $telegram->sendMessage(['chat_id' => $chatId, 'text' => "ربات دوم ست شد: {$settings['botId']}"]);
                saveSettings($settings, $settingsFile);
                unset($states[$chatId]);
                break;
        }
        file_put_contents($stateFile, json_encode($states));
        showMainMenu($telegram, $chatId);
        exit;
    }

    // منو و دستورات
    if ($text === '/start') {
        $telegram->sendMessage([
            'chat_id' => $chatId,
            'text' => 'سلام! من ربات فوروارد با تغییر کپشنم. از منو استفاده کن.'
        ]);
        showMainMenu($telegram, $chatId);
    } elseif ($text === '/help') {
        $telegram->sendMessage([
            'chat_id' => $chatId,
            'text' => "دستورات و دکمه‌ها:\n- ست کپشن قدیمی/جدید: برای تغییر آی‌دی\n- ست کانال/ربات دوم: برای مقصد\n- تنظیمات مقصد: انتخاب کانال یا ربات\n- نمایش تنظیمات: ببین تنظیمات فعلی\nپست بفرست تا پردازش کنم!"
        ]);
    } elseif ($text === 'ست کپشن قدیمی') {
        $states[$chatId] = 'waiting_old';
        $telegram->sendMessage(['chat_id' => $chatId, 'text' => 'آی‌دی قدیمی کانال رو بدون @ وارد کن (مثلا oldchannel):']);
        file_put_contents($stateFile, json_encode($states));
    } elseif ($text === 'ست کپشن جدید') {
        $states[$chatId] = 'waiting_new';
        $telegram->sendMessage(['chat_id' => $chatId, 'text' => 'آی‌دی جدید کانال رو بدون @ وارد کن (مثلا newchannel):']);
        file_put_contents($stateFile, json_encode($states));
    } elseif ($text === 'ست کانال') {
        $states[$chatId] = 'waiting_channel';
        $telegram->sendMessage(['chat_id' => $chatId, 'text' => 'آی‌دی کانال مقصد رو وارد کن (مثلا @mychannel):']);
        file_put_contents($stateFile, json_encode($states));
    } elseif ($text === 'ست ربات دوم') {
        $states[$chatId] = 'waiting_bot';
        $telegram->sendMessage(['chat_id' => $chatId, 'text' => 'آی‌دی ربات دوم یا چت مقصد رو وارد کن (مثلا @mysecondbot):']);
        file_put_contents($stateFile, json_encode($states));
    } elseif ($text === 'نمایش تنظیمات') {
        $telegram->sendMessage([
            'chat_id' => $chatId,
            'text' => "تنظیمات فعلی:\nآی‌دی قدیمی: {$settings['oldId']}\nآی‌دی جدید: {$settings['newId']}\nکانال: {$settings['channelId']}\nربات دوم: {$settings['botId']}\nمقصد فعلی: " . ($settings['destination'] === 'channel' ? 'کانال' : 'ربات دوم')
        ]);
    } elseif ($text === 'تنظیمات مقصد') {
        $telegram->sendMessage([
            'chat_id' => $chatId,
            'text' => 'مقصد ارسال پست‌ها رو انتخاب کن:',
            'reply_markup' => [
                'keyboard' => [['ارسال به کانال', 'ارسال به ربات']],
                'resize_keyboard' => true,
                'one_time_keyboard' => true
            ]
        ]);
    } elseif ($text === 'ارسال به کانال') {
        $settings['destination'] = 'channel';
        $telegram->sendMessage(['chat_id' => $chatId, 'text' => 'مقصد به کانال تغییر کرد.']);
        saveSettings($settings, $settingsFile);
        showMainMenu($telegram, $chatId);
    } elseif ($text === 'ارسال به ربات') {
        $settings['destination'] = 'bot';
        $telegram->sendMessage(['chat_id' => $chatId, 'text' => 'مقصد به ربات دوم تغییر کرد.']);
        saveSettings($settings, $settingsFile);
        showMainMenu($telegram, $chatId);
    } else {
        // پردازش پست‌ها
        processMessage($telegram, $message, $settings, $settingsFile);
    }
}

// تابع نمایش منو
function showMainMenu($telegram, $chatId) {
    $telegram->sendMessage([
        'chat_id' => $chatId,
        'text' => 'منو اصلی:',
        'reply_markup' => [
            'keyboard' => [
                ['ست کپشن قدیمی', 'ست کپشن جدید'],
                ['ست کانال', 'ست ربات دوم'],
                ['تنظیمات مقصد', 'نمایش تنظیمات']
            ],
            'resize_keyboard' => true,
            'one_time_keyboard' => false
        ]
    ]);
}

// تابع پردازش پیام
function processMessage($telegram, $message, $settings, $settingsFile) {
    $chatId = $message['chat']['id'];
    $messageId = $message['message_id'];

    // مدیریت آلبوم (media group)
    if (isset($message['media_group_id'])) {
        $groupId = $message['media_group_id'];
        $groupFile = __DIR__ . "/media_groups/$groupId.json";
        if (!file_exists(dirname($groupFile))) {
            mkdir(dirname($groupFile), 0755, true);
        }
        $groups = file_exists($groupFile) ? json_decode(file_get_contents($groupFile), true) : [];
        $groups[] = $message;
        file_put_contents($groupFile, json_encode($groups));
        return; // پردازش با cron
    }

    // کپشن
    $caption = $message['caption'] ?? $message['text'] ?? '';
    if ($caption) {
        $caption = preg_replace(
            "/@{$settings['oldId']}|t\.me\/{$settings['oldId']}/",
            function($match) use ($settings) {
                return str_starts_with($match[0], '@') ? "@{$settings['newId']}" : "t.me/{$settings['newId']}";
            },
            $caption
        );
    }

    // مقصد
    $target = $settings['destination'] === 'channel' ? $settings['channelId'] : $settings['botId'];

    // ارسال پست
    sendToTarget($telegram, $message, $caption, $target);

    // حذف پیام و تاییدیه
    try {
        $telegram->deleteMessage(['chat_id' => $chatId, 'message_id' => $messageId]);
        $telegram->sendMessage([
            'chat_id' => $chatId,
            'text' => "پست پردازش و ارسال شد به " . ($settings['destination'] === 'channel' ? 'کانال' : 'ربات دوم') . "!"
        ]);
    } catch (Exception $e) {
        $telegram->sendMessage([
            'chat_id' => $chatId,
            'text' => "پست ارسال شد، اما خطا در حذف پیام: " . $e->getMessage()
        ]);
    }
}

// تابع ارسال به مقصد
function sendToTarget($telegram, $message, $caption, $target) {
    $params = ['chat_id' => $target, 'caption' => $caption, 'parse_mode' => 'HTML'];

    try {
        if (isset($message['photo'])) {
            $telegram->sendPhoto(array_merge($params, [
                'photo' => $message['photo'][count($message['photo']) - 1]['file_id']
            ]));
        } elseif (isset($message['video'])) {
            $telegram->sendVideo(array_merge($params, ['video' => $message['video']['file_id']]));
        } elseif (isset($message['audio'])) {
            $telegram->sendAudio(array_merge($params, ['audio' => $message['audio']['file_id']]));
        } elseif (isset($message['document'])) {
            $telegram->sendDocument(array_merge($params, ['document' => $message['document']['file_id']]));
        } elseif ($caption) {
            $telegram->sendMessage(array_merge($params, ['text' => $caption]));
        } else {
            $telegram->forwardMessage([
                'chat_id' => $target,
                'from_chat_id' => $message['chat']['id'],
                'message_id' => $message['message_id']
            ]);
        }
    } catch (Exception $e) {
        error_log("Error sending to target: " . $e->getMessage());
    }
}
?>