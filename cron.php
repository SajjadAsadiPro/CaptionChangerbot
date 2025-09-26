<?php
require 'vendor/autoload.php';
use Telegram\Bot\Api;

// توکن
require 'config.php';
$telegram = new Api(BOT_TOKEN);
$settingsFile = __DIR__ . '/settings.json';
$settings = file_exists($settingsFile) ? json_decode(file_get_contents($settingsFile), true) : [];

// تابع جایگزین برای str_starts_with
if (!function_exists('str_starts_with')) {
    function str_starts_with($haystack, $needle) {
        return substr($haystack, 0, strlen($needle)) === $needle;
    }
}

// تابع پردازش آلبوم‌ها
function processMediaGroups($telegram, $settings, $settingsFile) {
    $groupDir = __DIR__ . '/media_groups';
    if (!file_exists($groupDir)) return;

    foreach (glob("$groupDir/*.json") as $groupFile) {
        $groups = json_decode(file_get_contents($groupFile), true);
        if (!$groups) continue;

        // پیدا کردن کپشن
        $caption = '';
        for ($i = count($groups) - 1; $i >= 0; $i--) {
            if (isset($groups[$i]['caption'])) {
                $caption = $groups[$i]['caption'];
                break;
            }
        }
        if ($caption) {
            $caption = preg_replace(
                "/@{$settings['oldId']}|t\.me\/{$settings['oldId']}/",
                function($match) use ($settings) {
                    return str_starts_with($match[0], '@') ? "@{$settings['newId']}" : "t.me/{$settings['newId']}";
                },
                $caption
            );
        }

        // ساخت آرایه مدیا
        $media = [];
        foreach ($groups as $index => $msg) {
            $item = ['caption' => $index === 0 ? $caption : null, 'parse_mode' => 'HTML'];
            if (isset($msg['photo'])) {
                $item['type'] = 'photo';
                $item['media'] = $msg['photo'][count($msg['photo']) - 1]['file_id'];
            } elseif (isset($msg['video'])) {
                $item['type'] = 'video';
                $item['media'] = $msg['video']['file_id'];
            } elseif (isset($msg['audio'])) {
                $item['type'] = 'audio';
                $item['media'] = $msg['audio']['file_id'];
            } elseif (isset($msg['document'])) {
                $item['type'] = 'document';
                $item['media'] = $msg['document']['file_id'];
            } else {
                continue;
            }
            $media[] = $item;
        }

        // ارسال آلبوم
        if ($media) {
            $target = $settings['destination'] === 'channel' ? $settings['channelId'] : $settings['botId'];
            try {
                $telegram->sendMediaGroup(['chat_id' => $target, 'media' => $media]);
            } catch (Exception $e) {
                error_log("Error sending media group: " . $e->getMessage());
            }
        }

        // حذف پیام‌ها و تاییدیه
        foreach ($groups as $msg) {
            try {
                $telegram->deleteMessage(['chat_id' => $msg['chat']['id'], 'message_id' => $msg['message_id']]);
            } catch (Exception $e) {
                error_log("Error deleting message: " . $e->getMessage());
            }
        }
        try {
            $telegram->sendMessage([
                'chat_id' => $groups[0]['chat']['id'],
                'text' => "آلبوم پردازش و ارسال شد به " . ($settings['destination'] === 'channel' ? 'کانال' : 'ربات دوم') . "!"
            ]);
        } catch (Exception $e) {
            error_log("Error sending confirmation: " . $e->getMessage());
        }

        unlink($groupFile); // پاک کردن فایل گروه
    }
}

processMediaGroups($telegram, $settings, $settingsFile);
?>