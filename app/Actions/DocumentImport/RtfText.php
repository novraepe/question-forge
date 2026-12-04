<?php

namespace App\Actions\DocumentImport;

class RtfText
{
    public static function escape(string $text): string
    {
        $escaped = strtr($text, ["\r\n" => "\n", "\r" => "\n", '\\' => '\\\\', '{' => '\\{', '}' => '\\}']);

        return preg_replace_callback('/[^\x20-\x7e]/u', function (array $match): string {
            return match ($match[0]) {
                "\n" => '\\line ',
                "\t" => '\\tab ',
                default => self::unicode($match[0]),
            };
        }, $escaped) ?? '';
    }

    private static function unicode(string $character): string
    {
        $units = unpack('v*', mb_convert_encoding($character, 'UTF-16LE', 'UTF-8')) ?: [];
        $escape = '';
        foreach ($units as $unit) {
            $escape .= '\\u'.($unit > 32767 ? $unit - 65536 : $unit).'?';
        }

        return $escape;
    }
}
