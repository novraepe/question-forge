<?php

namespace App\Actions\DocumentImport;

class TemplateText
{
    public const string EncodingMarker = 'TEXT_ENCODING: ESCAPED';

    public const string MetadataPattern = '/^(TYPE|NAME|MARK|PENALTY|CASE_SENSITIVE|SHUFFLE|ANSWER|FRACTIONS|DIFFICULTY|BLOOM|FEEDBACK)\s*:\s*(.*)$/iu';

    public static function encode(string $text): string
    {
        return strtr(str_replace(["\r\n", "\r"], "\n", $text), ['\\' => '\\\\', '|' => '\\|', "\n" => '\\n']);
    }

    public static function decode(string $text): string
    {
        return strtr($text, ['\\\\' => '\\', '\\|' => '|', '\\n' => "\n"]);
    }

    /** @return list<string> */
    public static function fields(string $text, bool $escaped, int $limit = PHP_INT_MAX): array
    {
        $fields = $escaped ? (preg_split('~\\\\.(*SKIP)(*F)|\|~s', $text, $limit) ?: [$text]) : explode('|', $text, $limit);

        return array_map(fn (string $value): string => $escaped ? self::decode(trim($value)) : trim($value), $fields);
    }

    public static function quoteParagraph(string $paragraph): string
    {
        $marker = trim($paragraph);

        return str_starts_with($marker, '\\')
            || in_array(strtoupper($marker), ['[QUESTION]', '[END]', self::EncodingMarker], true)
            || preg_match(self::MetadataPattern, $marker) === 1
            || preg_match('/^(PAIR\s*:|[A-L][.)]\s+\S)/iu', $marker) === 1
            ? '\\'.$paragraph
            : $paragraph;
    }
}
