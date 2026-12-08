<?php

declare(strict_types=1);

namespace App\Support\Messaging;

use App\Support\I18n\LocalNumber;

/**
 * WHAT A FILE IN A CONVERSATION MAY BE — the one definition (2026-10-06), read by team chat, the owner chat and the
 * Inbox's replies to guests and owners, so a picture or a voice note that one of them accepts the others accept too.
 *
 * ⚠️ Types are judged by the file's OWN bytes: Laravel's `mimes` rule checks the extension the detected type implies,
 * never the name it was sent with. 🔬 An audio-only WebM (Chrome's voice notes) reads as `video/webm` and Safari's MP4 as
 * `video/mp4` (PHP's finfo), so a voice note accepts those — through the voice field only, never as an ordinary file.
 */
final class ChatFiles
{
    /** Pictures and documents (the owner chat's list since GATE 2 of the owner messages). */
    public const FILE_EXTENSIONS = 'jpeg,jpg,png,webp,gif,pdf,doc,docx,xls,xlsx,csv,txt';

    public const VOICE_EXTENSIONS = 'webm,weba,ogg,oga,opus,m4a,mp4,mp3,mpga,wav';

    public const MAX_FILES = 5;

    public const MAX_KB = 10240;

    public const MAX_VOICE_SECONDS = 180;

    /** Pictures shown in place; anything else downloads. */
    public const INLINE_PICTURES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    /** The audio type a voice note is played as, by what its bytes read as. */
    private const VOICE_TYPES = [
        'video/webm' => 'audio/webm', 'audio/webm' => 'audio/webm',
        'video/mp4' => 'audio/mp4', 'audio/mp4' => 'audio/mp4', 'audio/x-m4a' => 'audio/mp4',
        'audio/ogg' => 'audio/ogg', 'application/ogg' => 'audio/ogg', 'audio/opus' => 'audio/ogg',
        'audio/mpeg' => 'audio/mpeg', 'audio/x-wav' => 'audio/wav', 'audio/wav' => 'audio/wav',
    ];

    /** The audio type to serve a voice note as, or null when its bytes are not a voice note we play. */
    public static function voiceType(string $detected): ?string
    {
        return self::VOICE_TYPES[$detected] ?? null;
    }

    /** A voice note's length as the page reported it, kept within the cap (null when it said nothing). */
    public static function seconds(mixed $value): ?int
    {
        return is_numeric($value) ? max(1, min(self::MAX_VOICE_SECONDS, (int) $value)) : null;
    }

    /**
     * What one message may carry on THIS server, read where the page is served (the web server's PHP can differ from the
     * command line's): each file at most `mb` (our 10 MB, or PHP's own upload ceiling when lower) and all of it together at
     * most `post_bytes` (PHP's request ceiling, less room for the words). The pages check a message against these BEFORE
     * sending — past PHP's ceiling the files would arrive as nothing and the refusal would name the wrong cause (the
     * independent review, 2026-10-06).
     *
     * ⚠️ `mb` is the raw figure (0.0625 at a 64 KB limit) — data for a page's script, never words: a sentence names a limit
     *    through {@see limitSentence()} (2026-12-08).
     *
     * @return array{file_bytes: int, mb: int|float, post_bytes: int}
     */
    public static function limits(): array
    {
        $upload = ini_parse_quantity((string) ini_get('upload_max_filesize'));
        $file = $upload > 0 ? min(self::MAX_KB * 1024, $upload) : self::MAX_KB * 1024;
        $post = ini_parse_quantity((string) ini_get('post_max_size'));

        return [
            'file_bytes' => $file,
            'mb' => $file / 1048576,
            'post_bytes' => $post > 0 ? max(0, $post - 65536) : PHP_INT_MAX,
        ];
    }

    /** Laravel validates uploaded files in KiB, including fractional KiB for a byte-sized PHP limit. */
    public static function maxFileRule(int $fileBytes): string
    {
        return 'max:'.($fileBytes / 1024);
    }

    /**
     * A size LIMIT as a person reads it — the ONE rule for every sentence that names one (a file, a voice note, a whole
     * message; the server's refusals and the pages' own checks alike). 2026-12-08, D-UPLOAD-MESSAGE-WORDING: the sentences
     * printed the raw figure — "0.0625 MB" at a 64 KB limit, and the request budget floored to whole MB, "over 0 MB".
     *
     *   · from 1 MB up: MB, at most one decimal ("10", "1.5"), in the reader's decimal mark;
     *   · below 1 MB: whole KB ("960");
     *   · rounded DOWN, so the figure never promises more than the server takes ("up to 1.4 MB" at 1.46 MB — and a file
     *     "over 1.4 MB" is still over it), and never 0: the smallest said is 1 KB (a limit under 1 KB holds no real file).
     *
     * @return array{unit: 'mb'|'kb', figure: string}
     */
    public static function limitFigure(int $bytes): array
    {
        if ($bytes >= 1048576) {
            // whole MB, then the tenths of the rest — never $bytes * 10, which overflows at "no request limit" (PHP_INT_MAX)
            $whole = intdiv($bytes, 1048576);
            $tenth = intdiv(($bytes % 1048576) * 10, 1048576);

            return ['unit' => 'mb', 'figure' => LocalNumber::decimal($tenth === 0 ? (string) $whole : $whole.'.'.$tenth)];
        }

        return ['unit' => 'kb', 'figure' => (string) max(1, intdiv($bytes, 1024))];
    }

    /**
     * A sentence that names a size limit, in the reader's language ({@see limitFigure()}): $mbKey with the figure as
     * :$mbName from 1 MB up, else $kbKey with it as :kb. ⚠️ Both keys are written out whole at every call: the translation
     * tools find a key by its literal text, so a key built from a prefix would read to them as unused.
     *
     * @param  array<string, string>  $replace  the sentence's other parts — a file's :name, or ':name' kept for a page's script
     */
    public static function limitSentence(int $bytes, string $mbKey, string $kbKey, array $replace = [], string $mbName = 'mb'): string
    {
        $size = self::limitFigure($bytes);

        return $size['unit'] === 'mb'
            ? (string) __($mbKey, [$mbName => $size['figure']] + $replace)
            : (string) __($kbKey, ['kb' => $size['figure']] + $replace);
    }

    /** A file's size, short. */
    public static function humanSize(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1).' MB';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024).' KB';
        }

        return $bytes.' B';
    }

    /**
     * The name a file was sent with, kept safe for a header and a page: no path separators, no control characters and no
     * invisible formatting characters — ⚠️ a right-to-left override makes "invoice‮fdp.vbs" read as "invoicesbv.pdf".
     */
    public static function sentName(string $name, string $fallback): string
    {
        $name = (string) preg_replace('/[\x00-\x1F\x7F\p{Cf}]/u', '', $name);
        $name = trim(str_replace(['/', '\\'], '-', $name));

        return $name !== '' ? mb_substr($name, 0, 150) : $fallback;
    }

    /**
     * The name a file is shown and downloaded under — its own name, with the extension its BYTES earned (the stored
     * file's, decided by the detected type). A name that claims another kind keeps its words and loses the claim:
     * "invoice.vbs" holding text downloads as "invoice.txt" (the independent review, 2026-10-06). Within one kind
     * (`jpg`/`jpeg`, `txt`/`csv`) the sender's own name stands — a CSV stays a CSV.
     */
    public static function displayName(string $sent, string $storedPath, ?string $fallback = null): string
    {
        $fallback ??= __('php/support/messaging/chat_files.attachment');   // shown when a file came with no name of its own
        $name = self::sentName($sent, $fallback);
        $earned = strtolower((string) pathinfo($storedPath, PATHINFO_EXTENSION));
        $earned = $earned !== '' ? $earned : 'bin';
        $claimed = preg_match('/\.([A-Za-z0-9]{1,8})$/', $name, $m) === 1 ? strtolower($m[1]) : '';

        if ($claimed === $earned || self::sameKind($claimed, $earned)) {
            return $name;
        }
        $base = $claimed !== '' ? mb_substr($name, 0, mb_strlen($name) - strlen($claimed) - 1) : $name;

        return (trim($base) !== '' ? trim($base) : $fallback).'.'.$earned;
    }

    private static function sameKind(string $a, string $b): bool
    {
        foreach ([['jpg', 'jpeg'], ['txt', 'csv']] as $kind) {
            if (in_array($a, $kind, true) && in_array($b, $kind, true)) {
                return true;
            }
        }

        return false;
    }
}
