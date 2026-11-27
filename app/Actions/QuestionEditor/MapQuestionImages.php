<?php

namespace App\Actions\QuestionEditor;

class MapQuestionImages
{
    /** @param array<mixed> $values
     * @param  array<string, string>  $replacements
     * @return array<mixed>
     */
    public function handle(array $values, array $replacements, string $attribute = 'mediaId'): array
    {
        if (($values['type'] ?? null) === 'image') {
            $id = data_get($values, 'attrs.mediaId');

            if (is_string($id) && isset($replacements[$id])) {
                $values['attrs'][$attribute] = $replacements[$id];
            }

            return $values;
        }

        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = $this->handle($value, $replacements, $attribute);
            }
        }

        return $values;
    }
}
