<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

class Text
{
    /** Plain text people typed, made safe for the page: escaped, with links and line breaks. */
    public static function html(?string $text): HtmlString
    {
        $safe = e(trim((string) $text));
        $safe = preg_replace_callback('~https?://[^\s<]+~i', function ($m) {
            // The text is escaped already, so a trailing entity such as &quot; is punctuation, not part of the address.
            preg_match('/^(.*?)((?:&(?:quot|\#039|gt|lt);|[.,;:!?)])*)$/s', $m[0], $p);

            return '<a href="'.$p[1].'" target="_blank" rel="noopener noreferrer nofollow">'.$p[1].'</a>'.$p[2];
        }, $safe);

        return new HtmlString(nl2br($safe, false));
    }
}
