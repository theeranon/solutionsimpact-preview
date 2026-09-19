<?php
declare(strict_types=1);

namespace App;

use RuntimeException;

final class TemplateFields
{
    public static function normalize(array $fields, float $pageWidth, float $pageHeight, array $allowedKeys): array
    {
        if ($pageWidth <= 0 || $pageHeight <= 0) {
            throw new RuntimeException('Template page dimensions are invalid.');
        }
        if (count($fields) > 50) {
            throw new RuntimeException('A template may contain at most 50 fields.');
        }
        $allowedKeys = array_values(array_unique(array_filter(array_map('strval', $allowedKeys))));
        $normalized = [];
        foreach ($fields as $index => $field) {
            $position = $index + 1;
            if (!is_array($field)) {
                throw new RuntimeException("Field {$position} is invalid.");
            }
            $key = trim((string) ($field['key'] ?? ''));
            $label = trim((string) ($field['label'] ?? $key));
            if (!preg_match('/^[a-z][a-z0-9_]{0,63}$/', $key) || !in_array($key, $allowedKeys, true)) {
                throw new RuntimeException("Field {$position} uses an unsupported key.");
            }
            if ($label === '' || mb_strlen($label) > 190) {
                throw new RuntimeException("Field {$position} label is invalid.");
            }
            $x = self::number($field['x_mm'] ?? null, "Field {$position} X");
            $y = self::number($field['y_mm'] ?? null, "Field {$position} Y");
            $width = self::number($field['width_mm'] ?? null, "Field {$position} width");
            $fontSize = self::number($field['font_size_pt'] ?? null, "Field {$position} font size");
            $align = (string) ($field['align'] ?? 'center');
            if ($x < 0 || $y < 0 || $width < 1 || $x + $width > $pageWidth + 0.001 || $y > $pageHeight - 1) {
                throw new RuntimeException("Field {$position} must stay inside the page.");
            }
            if ($fontSize < 6 || $fontSize > 96) {
                throw new RuntimeException("Field {$position} font size must be between 6 and 96 pt.");
            }
            if (!in_array($align, ['left', 'center', 'right'], true)) {
                throw new RuntimeException("Field {$position} alignment is invalid.");
            }
            $normalized[] = [
                'key' => $key,
                'label' => $label,
                'x_mm' => round($x, 3),
                'y_mm' => round($y, 3),
                'width_mm' => round($width, 3),
                'font_size_pt' => round($fontSize, 2),
                'align' => $align,
            ];
        }
        return $normalized;
    }

    private static function number(mixed $value, string $label): float
    {
        if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric($value))) {
            throw new RuntimeException($label . ' must be numeric.');
        }
        $number = (float) $value;
        if (is_nan($number) || is_infinite($number)) {
            throw new RuntimeException($label . ' is invalid.');
        }
        return $number;
    }
}
