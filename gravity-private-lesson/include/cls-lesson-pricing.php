<?php
namespace skibacs\coaching;

use Exception;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * LessonPricing
 *
 * Administrator-managed pricing for private and household lessons.
 *
 *  - Seed data:   build/env/lesson-pricing.json (from sample/env/ in a source
 *    checkout, from the settings of the site in a deployed package)
 *  - Runtime store: WP option 'pl_lesson_pricing' (integer cents, not
 *    autoloaded), written only by the admin card.
 *
 * Exactly eight values exist: for each lesson kind (private, household) and
 * each day type (weekday, weekend), a base rate and a per-additional-person
 * fee. There is no per-lesson, per-sport, or per-time-slot override.
 *
 * Values are held as integer cents so a figure with direct financial effect
 * never accumulates float drift. Cents are an internal representation: the
 * admin card reads and writes decimal currency and no cent value is shown.
 *
 * Reading never writes. A missing or malformed member falls back, in order,
 * to the four-key value this option held before the eight-rate model, then to
 * the packaged seed for that member, then to zero cents; a booking-time read
 * therefore never repairs or persists the option. An option written before
 * the eight-rate model keeps charging exactly what it charged, with no
 * migration step.
 */
class LessonPricing
{
    public const OPTION_KEY = 'pl_lesson_pricing';
    public const SEED_RELPATH = 'build/env/lesson-pricing.json';

    /**
     * Sample seed. Keeps a source checkout working without a build; it is not
     * part of a deployed package.
     */
    public const SEED_RELPATH_SOURCE = 'sample/env/lesson-pricing.json';

    public const WEEKDAY = 'weekday';
    public const WEEKEND = 'weekend';

    /**
     * Lesson kinds. The `_KIND` suffix keeps the constant readable as a
     * lesson-kind value rather than a visibility keyword at the call site.
     */
    public const PRIVATE_KIND   = 'private';
    public const HOUSEHOLD_KIND = 'household';

    /** Decimal (posted / seeded) key => stored cents key, in canonical order. */
    public const MEMBERS = [
        'private_weekday_base'   => 'private_weekday_base_cents',
        'private_weekend_base'   => 'private_weekend_base_cents',
        'private_weekday_addl'   => 'private_weekday_addl_cents',
        'private_weekend_addl'   => 'private_weekend_addl_cents',
        'household_weekday_base' => 'household_weekday_base_cents',
        'household_weekend_base' => 'household_weekend_base_cents',
        'household_weekday_addl' => 'household_weekday_addl_cents',
        'household_weekend_addl' => 'household_weekend_addl_cents',
    ];

    /**
     * Member => the pre-eight-rate key it falls back to.
     *
     * Both household day types read the legacy weekend pair because every
     * multi-day lesson was weekend-priced before this model, so an option that
     * predates it keeps charging the same amounts.
     */
    private const LEGACY_MAP = [
        'private_weekday_base'   => 'weekday_base_cents',
        'private_weekend_base'   => 'weekend_base_cents',
        'private_weekday_addl'   => 'weekday_addl_cents',
        'private_weekend_addl'   => 'weekend_addl_cents',
        'household_weekday_base' => 'weekend_base_cents',
        'household_weekend_base' => 'weekend_base_cents',
        'household_weekday_addl' => 'weekend_addl_cents',
        'household_weekend_addl' => 'weekend_addl_cents',
    ];

    private const WEEKEND_PREFIXES = ['saturday', 'sunday'];
    private const WEEKDAY_PREFIXES = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'];

    private static $instance = null;

    /** @var array<string,int> cents key => non-negative integer cents */
    private $pricing = [];

    public static function get_instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        $this->pricing = $this->load();
    }

    /** Reset cached singleton (mainly for tests). */
    public static function reset(): void
    {
        self::$instance = null;
    }

    // --------------------------------------------------------------------
    // Load / normalize
    // --------------------------------------------------------------------

    /**
     * Terminal per-member chain: valid stored cents, else the valid mapped
     * legacy value, else the valid seeded value for that member, else zero.
     * Both key spaces come from the one option read; nothing is persisted.
     */
    private function load(): array
    {
        $stored = function_exists('get_option') ? get_option(self::OPTION_KEY, null) : null;
        if (!is_array($stored)) {
            $stored = [];
        }

        $seed = null;
        $out = [];
        foreach (self::MEMBERS as $decimal_key => $cents_key) {
            $cents = self::sanitize_cents($stored[$cents_key] ?? null);
            if ($cents === null) {
                $cents = self::sanitize_cents($stored[self::LEGACY_MAP[$decimal_key]] ?? null);
            }
            if ($cents === null) {
                if ($seed === null) {
                    $seed = $this->read_seed();
                }
                $cents = self::seeded_cents($seed, $decimal_key);
            }
            $out[$cents_key] = $cents === null ? 0 : $cents;
        }
        return $out;
    }

    private static function seeded_cents(array $seed, string $decimal_key): ?int
    {
        if (!isset($seed[$decimal_key]) || !self::is_valid_decimal($seed[$decimal_key])) {
            return null;
        }
        return self::to_cents((string) $seed[$decimal_key]);
    }

    /** Accepts a non-negative integer, or its digit-string equivalent. */
    private static function sanitize_cents($value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }
        if (is_string($value) && ctype_digit(trim($value)) && trim($value) !== '') {
            return (int) trim($value);
        }
        return null;
    }

    private static function is_valid_decimal($value): bool
    {
        if (!is_scalar($value)) {
            return false;
        }
        $trimmed = trim((string) $value);
        return $trimmed !== '' && is_numeric($trimmed) && (float) $trimmed >= 0;
    }

    /**
     * Resolve the seed file, preferring the deployed copy in build/env/ and
     * falling back to the source tree so an unbuilt checkout still seeds.
     */
    private function seed_path(): string
    {
        $base = defined('PL_PLUGIN_DIR') ? PL_PLUGIN_DIR : '';
        foreach ([self::SEED_RELPATH, self::SEED_RELPATH_SOURCE] as $rel) {
            if (is_readable($base . $rel)) {
                return $base . $rel;
            }
        }
        return $base . self::SEED_RELPATH;
    }

    private function read_seed(): array
    {
        $path = $this->seed_path();
        if (!is_readable($path)) {
            return [];
        }
        $raw = file_get_contents($path);
        if ($raw === false || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || empty($decoded['pricing']) || !is_array($decoded['pricing'])) {
            return [];
        }
        return $decoded['pricing'];
    }

    // --------------------------------------------------------------------
    // Read API
    // --------------------------------------------------------------------

    /** @return array<string,int> the eight normalized cents values */
    public function all(): array
    {
        return $this->pricing;
    }

    /** Current values as decimal strings, keyed by their posted names. */
    public function all_decimals(): array
    {
        $out = [];
        foreach (self::MEMBERS as $decimal_key => $cents_key) {
            $out[$decimal_key] = self::to_decimal((int) $this->pricing[$cents_key]);
        }
        return $out;
    }

    /**
     * The single price quote. Everything charged for a booking derives from
     * this one calculation, in integer cents, and from exactly one
     * (kind, day type) cell: a base is never paired with another cell's fee.
     *
     * @return array{base:int,fee:int,additional:int,total:int}
     */
    public function price_cents(string $kind, string $day_type, int $students): array
    {
        $base = $this->base_cents($kind, $day_type);
        $fee  = $this->additional_cents($kind, $day_type);

        $additional = max(0, $students - 1) * $fee;

        return [
            'base'       => $base,
            'fee'        => $fee,
            'additional' => $additional,
            'total'      => $base + $additional,
        ];
    }

    /** The base rate in cents for a lesson kind and day type. */
    public function base_cents(string $kind, string $day_type): int
    {
        return (int) $this->pricing[self::cell($kind, $day_type) . '_base_cents'];
    }

    /** The per-additional-person fee in cents for a lesson kind and day type. */
    public function additional_cents(string $kind, string $day_type): int
    {
        return (int) $this->pricing[self::cell($kind, $day_type) . '_addl_cents'];
    }

    /**
     * The one cell selector. Unexpected input normalizes to the same defaults
     * the resolvers use, so no lookup can miss a key.
     */
    private static function cell(string $kind, string $day_type): string
    {
        $kind = $kind === self::PRIVATE_KIND ? self::PRIVATE_KIND : self::HOUSEHOLD_KIND;
        $day  = $day_type === self::WEEKDAY ? self::WEEKDAY : self::WEEKEND;

        return $kind . '_' . $day;
    }

    /**
     * Lesson kind of a row, from its catalog duration alone. A single-day
     * lesson is private; everything else - including an unrecognized, empty,
     * or missing duration - is household.
     *
     * The household default makes the classification total, so no catalog
     * state can yield an undefined price. It is a determinism choice, not a
     * claim that household is the safer amount: nothing constrains a
     * household rate to exceed the corresponding private rate.
     */
    public static function resolve_lesson_kind(array $lesson_row): string
    {
        $duration = strtolower(trim((string) ($lesson_row['duration'] ?? '')));

        return $duration === 'single-day' ? self::PRIVATE_KIND : self::HOUSEHOLD_KIND;
    }

    /**
     * Day type of a lesson row, from its start time slot alone, in rule order:
     *   1. a time slot starting Saturday or Sunday is weekend
     *   2. a time slot starting Monday..Friday is weekday
     *   3. anything else (blank or unrecognized) is weekend
     *
     * The lesson's duration is not consulted: a household lesson that starts
     * on a Friday is a weekday lesson.
     */
    public static function resolve_day_type(array $lesson_row): string
    {
        $slot = strtolower(trim((string) ($lesson_row['time_slot'] ?? '')));

        foreach (self::WEEKEND_PREFIXES as $day) {
            if (strpos($slot, $day) === 0) {
                return self::WEEKEND;
            }
        }
        foreach (self::WEEKDAY_PREFIXES as $day) {
            if (strpos($slot, $day) === 0) {
                return self::WEEKDAY;
            }
        }

        return self::WEEKEND;
    }

    // --------------------------------------------------------------------
    // Conversion
    // --------------------------------------------------------------------

    /** The single decimal-to-cents boundary. */
    public static function to_cents(string $decimal): int
    {
        return (int) round((float) trim($decimal) * 100);
    }

    /** The single cents-to-decimal boundary. */
    public static function to_decimal(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    // --------------------------------------------------------------------
    // Write API (used by the admin card)
    // --------------------------------------------------------------------

    /**
     * Every member must be present, numeric after trimming, and >= 0.
     * Zero is a legitimate configured price.
     *
     * @throws Exception on the first invalid member, before anything is written
     */
    public function validate(array $decimals): void
    {
        foreach (self::MEMBERS as $decimal_key => $cents_key) {
            if (!array_key_exists($decimal_key, $decimals)) {
                throw new Exception("Missing price value: {$decimal_key}.");
            }
            $value = $decimals[$decimal_key];
            if (!is_scalar($value) || trim((string) $value) === '' || !is_numeric(trim((string) $value))) {
                throw new Exception("Price '{$decimal_key}' must be a number.");
            }
            if ((float) trim((string) $value) < 0) {
                throw new Exception("Price '{$decimal_key}' cannot be negative.");
            }
        }
    }

    /**
     * All-or-nothing save: validate all eight values, then write the option
     * once, non-autoloaded, containing only the eight canonical cents keys.
     * Any key the option held before - including a pre-eight-rate key - is
     * replaced, so it cannot later override a configured value.
     *
     * @throws Exception if any member is invalid; nothing is written
     */
    public function save(array $decimals): void
    {
        $this->validate($decimals);

        $cents = [];
        foreach (self::MEMBERS as $decimal_key => $cents_key) {
            $cents[$cents_key] = self::to_cents((string) $decimals[$decimal_key]);
        }

        if (function_exists('update_option')) {
            update_option(self::OPTION_KEY, $cents, false);
        }
        $this->pricing = $cents;
    }
}
