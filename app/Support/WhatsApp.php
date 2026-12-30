<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends one approved template message through Meta's WhatsApp Cloud API. Off until the WHATSAPP_ settings are in .env.
 * The template needs two body variables: {{1}} what happened, {{2}} the link.
 */
class WhatsApp
{
    public static function isOn(): bool
    {
        return filled(config('services.whatsapp.token')) && filled(config('services.whatsapp.phone_id')) && filled(config('services.whatsapp.template'));
    }

    public static function send(string $phone, string $what, string $url): bool
    {
        $c = config('services.whatsapp');
        $text = fn (string $v) => ['type' => 'text', 'text' => Str::limit(preg_replace('/\s+/', ' ', $v), 400)];
        try {
            $r = Http::withToken($c['token'])->timeout(15)->post("https://graph.facebook.com/{$c['version']}/{$c['phone_id']}/messages", [
                'messaging_product' => 'whatsapp', 'to' => preg_replace('/\D/', '', $phone), 'type' => 'template',
                'template' => ['name' => $c['template'], 'language' => ['code' => $c['language']], 'components' => [['type' => 'body', 'parameters' => [$text($what), $text($url)]]]],
            ]);
            if ($r->failed()) {
                report(new \RuntimeException('WhatsApp refused a message: '.$r->status().' '.Str::limit((string) $r->json('error.message'), 200)));
            }

            return $r->successful();
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Opens WhatsApp with the text ready to send. Needs no account or set-up. */
    public static function shareUrl(string $text): string
    {
        return 'https://wa.me/?text='.rawurlencode($text);
    }
}
