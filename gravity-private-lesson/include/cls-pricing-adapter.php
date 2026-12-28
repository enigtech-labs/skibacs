<?php
namespace skibacs\coaching;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * PricingFormAdapter
 *
 * The single Gravity Forms seam for administered pricing.
 *
 * Every input is explicit and already reduced to a scalar: the caller
 * resolves the lesson row, the lesson kind, the day type and the party size,
 * then hands over the three amounts that follow from them. This class reads
 * neither the request nor WordPress, resolves nothing itself, and unit-tests
 * without a live form.
 *
 * Writes are assignment-only and confined to the price-bearing properties of
 * the three product fields. Field ids, types, inputs, conditional logic and
 * the total field are never touched, so applying the adapter once, twice, or
 * on every page of the multi-page form yields identical output.
 */
class PricingFormAdapter
{
    /** Private (single-day) lesson product field. */
    public const FIELD_SINGLE_DAY = 136;

    /** Household (multi-day) lesson product field. */
    public const FIELD_MULTI_DAY = 137;

    /** Per-additional-person calculation product field. */
    public const FIELD_ADDITIONAL = 138;

    /** Party-size field referenced by field 138's calculation formula. */
    public const FIELD_STUDENTS = 89;

    public const LABEL_SINGLE_DAY = 'Private Lesson';
    public const LABEL_MULTI_DAY  = 'Household Group Lesson';

    /**
     * @param array $form                   Gravity Forms form object
     * @param int   $private_base_cents     Private base rate for the resolved day type
     * @param int   $household_base_cents   Household base rate for the resolved day type
     * @param int   $additional_fee_cents   Per-additional-person fee of the selected cell
     * @param int   $students               Party size, already coerced by the caller
     */
    public static function apply(
        array $form,
        int $private_base_cents,
        int $household_base_cents,
        int $additional_fee_cents,
        int $students
    ): array {
        if (empty($form['fields']) || !is_array($form['fields'])) {
            return $form;
        }

        $base_cents      = max(0, $private_base_cents);
        $multi_day_cents = max(0, $household_base_cents);
        $fee_cents       = max(0, $additional_fee_cents);
        $fee_decimal     = LessonPricing::to_decimal($fee_cents);

        $fields = $form['fields'];
        foreach ($fields as $index => $field) {
            switch (self::field_id($field)) {
                case self::FIELD_SINGLE_DAY:
                    $changes = [
                        'label'     => self::LABEL_SINGLE_DAY,
                        'basePrice' => '$' . LessonPricing::to_decimal($base_cents),
                    ];
                    break;
                case self::FIELD_MULTI_DAY:
                    $changes = [
                        'label'     => self::LABEL_MULTI_DAY,
                        'basePrice' => '$' . LessonPricing::to_decimal($multi_day_cents),
                    ];
                    break;
                case self::FIELD_ADDITIONAL:
                    $changes = [
                        'basePrice'          => '$' . $fee_decimal,
                        'calculationFormula' => self::formula($fields, $field, $fee_decimal),
                    ];
                    break;
                default:
                    continue 2;
            }
            $fields[$index] = self::assign($field, $changes);
        }

        $form['fields'] = $fields;
        return $form;
    }

    private static function field_id($field): int
    {
        if (is_object($field)) {
            return (int) ($field->id ?? 0);
        }
        return is_array($field) ? (int) ($field['id'] ?? 0) : 0;
    }

    private static function property($field, string $name, string $default = '')
    {
        if (is_object($field)) {
            return $field->{$name} ?? $default;
        }
        return is_array($field) ? ($field[$name] ?? $default) : $default;
    }

    /** Assignment-only write onto a copy, so the caller's form is untouched. */
    private static function assign($field, array $changes)
    {
        if (is_object($field)) {
            $copy = clone $field;
            foreach ($changes as $name => $value) {
                $copy->{$name} = $value;
            }
            return $copy;
        }
        if (is_array($field)) {
            foreach ($changes as $name => $value) {
                $field[$name] = $value;
            }
        }
        return $field;
    }

    /**
     * Gravity Forms keeps computing (students - 1) x fee itself, so only the
     * multiplier moves. It is the same normalized fee the PHP quote uses, and
     * the existing party-size merge tag is preserved.
     */
    private static function formula(array $fields, $field, string $fee_decimal): string
    {
        $existing = (string) self::property($field, 'calculationFormula');

        $tag = '';
        if (preg_match('/\{[^{}]*:' . self::FIELD_STUDENTS . '\}/', $existing, $matches)) {
            $tag = $matches[0];
        }
        if ($tag === '') {
            $tag = '{' . self::students_label($fields) . ':' . self::FIELD_STUDENTS . '}';
        }

        return '(' . $tag . '-1)*' . $fee_decimal;
    }

    private static function students_label(array $fields): string
    {
        foreach ($fields as $field) {
            if (self::field_id($field) === self::FIELD_STUDENTS) {
                $label = trim((string) self::property($field, 'label'));
                if ($label !== '') {
                    return $label;
                }
                break;
            }
        }
        return 'Number of Students';
    }
}
