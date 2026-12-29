<?php

namespace skibacs\lesson;

// Prevent direct access to the file
if (!defined('ABSPATH')) {
    exit;
}

use skibacs\core\GravityAbstract;
use \GFAPI;



class GravityLessonRegistration extends GravityAbstract
{
    private $error_message = null;

    public function __construct($session)
    {
        parent::__construct($session, 'group-lesson-registration');

        // Registered for every request: a notification can be sent outside the
        // form page, for example in the background or when it is resent.
        if ($this->form_id) {
            add_filter("gform_product_info_{$this->form_id}", [$this, 'handle_product_info'], 10, 1);
        }
    }

    protected function is_gravity_request()
    {
        if (is_admin()) {
            error_log('is_gravity_request: true, is_admin()');
            return true;
        }

        return parent::is_gravity_request();
    }

    public function enqueue_scripts(): void
    {
        // error_log('enqueue_scripts for GravityLessonRegistration');

        // Get the person field IDs using the lazy initialization method
        // $person_field_ids = $this->getPersonFieldIdMap();

        // Enqueue the script
        // wp_enqueue_script('gf-lesson', LR_PLUGIN_URL . 'asset/js/gf-lesson.js', array('jquery'), '1.0.0', true);

        // Localize script with additional data
        // wp_localize_script('gf-lesson', 'gform_custom_script_vars', array(
        //     'ajax_url' => admin_url('admin-ajax.php'),
        //     'form_id' => $this->form_id,
        //     'error_message' => $this->error_message,
        // ));
    }



    public function handle_admin_pre_rendering($form)
    {
        error_log('handle_admin_pre_rendering for GravityLessonRegistration');

        $form = $this->alter_product_label($form);
        $form = $this->sync_group_lesson_override($form);

        return $form;
    }

    public function handle_pre_rendering($form)
    {
        error_log('handle_pre_rendering for GravityLessonRegistration');

        $form = $this->alter_product_label($form);
        $form = $this->populate_order_summary($form);
        $form = $this->sync_group_lesson_override($form);

        return $form;
    }

    public function handle_validation($validation_result)
    {
        error_log('handle_validation');
        $validation_result = $this->validate_post_data($validation_result);
        $validation_result = $this->validate_lesson_capacity($validation_result);
        return $validation_result;
    }

    public function handle_pre_submission_filter($form)
    {
        error_log('handle_pre_submission_filter');

        $form = $this->alter_product_label($form);
        $form = $this->sync_group_lesson_override($form);
        return $form;
    }

    public function handle_pre_submission($form)
    {
        error_log('handle_pre_submission');

        $this->store_role_attribute($form);
        $this->hygiene_post_data($form);
    }

    public function handle_confirmation($confirmation, $form, $entry, $ajax)
    {
        error_log('handle_confirmation');
        $confirmation = $this->replace_variables($confirmation, $form, $entry);
        return $confirmation;
    }

    public function handle_notification($notification, $form, $entry)
    {
        error_log('handle_notification');
        $notification = $this->replace_variables($notification, $form, $entry);
        return $notification;
    }


    /**
     * Remove the price and the availability from the product names of an order.
     *
     * alter_product_label() adds them to the choices for the visitor of the form.
     * In an order they can be out of date or belong to another pricing tier, and
     * the order has its own price column. Prices and quantities are not changed.
     */
    public function handle_product_info($product_info)
    {
        if (!is_array($product_info) || !is_array($product_info['products'] ?? null)) {
            return $product_info;
        }

        foreach ($product_info['products'] as $id => $product) {
            if (is_string($product['name'] ?? null)) {
                $product_info['products'][$id]['name'] = $this->strip_label_suffix($product['name']);
            }
        }

        return $product_info;
    }

    /** Undo the suffix of alter_product_label(): " — $430.00 (5 left)". */
    private function strip_label_suffix(string $label): string
    {
        $availability = '\((?:\d+ left|Sold Out|Max \d+)\)';
        $pattern = '/(?:\s+—\s+\$\d+(?:\.\d{2})?(?:\s+' . $availability . ')?|\s+' . $availability . ')\s*$/u';

        return preg_replace($pattern, '', $label) ?? $label;
    }


    private function sync_group_lesson_override($form)
    {
        $fc = $this->session->fields;
        $fc->bind($form);

        for ($i = 1; $i <= 6; $i++) {
            $suffix = ($i === 1) ? '' : "_{$i}";

            try {
                $adult_meta = $fc->by_short_name("adult_group_lesson{$suffix}");
                $youth_meta = $fc->by_short_name("youth_group_lesson{$suffix}");
                $jetsters_meta = $fc->by_short_name("jetsters_group_lesson{$suffix}");
                $override_meta = $fc->by_short_name("group_lesson_admin_override{$suffix}");

                if (
                    !$adult_meta || !$adult_meta->gravity_field ||
                    !$youth_meta || !$youth_meta->gravity_field ||
                    !$jetsters_meta || !$jetsters_meta->gravity_field ||
                    !$override_meta || !$override_meta->gravity_field
                ) {
                    throw new \Exception("Missing field mapping for suffix {$suffix}");
                }

                $adult_choices = $adult_meta->gravity_field->choices ?? [];
                $youth_choices = $youth_meta->gravity_field->choices ?? [];
                $jetsters_choices = $jetsters_meta->gravity_field->choices ?? [];

                // Remove empty choices
                $adult_choices = array_filter($adult_choices, fn($c) => !empty($c['value']));
                $youth_choices = array_filter($youth_choices, fn($c) => !empty($c['value']));
                $jetsters_choices = array_filter($jetsters_choices, fn($c) => !empty($c['value']));

                // Prefix labels and values
                $adult_choices = array_map(function ($c) {
                    return [
                        'text' => 'Adult - ' . $c['text'],
                        'value' => 'Adult - ' . $c['value'],
                        'isSelected' => false,
                    ];
                }, $adult_choices);

                $youth_choices = array_map(function ($c) {
                    return [
                        'text' => 'Youth - ' . $c['text'],
                        'value' => 'Youth - ' . $c['value'],
                        'isSelected' => false,
                    ];
                }, $youth_choices);

                $jetsters_choices = array_map(function ($c) {
                    return [
                        'text' => 'Jetsters - ' . $c['text'],
                        'value' => 'Jetsters - ' . $c['value'],
                        'isSelected' => false,
                    ];
                }, $jetsters_choices);

                // Merge all lesson choices
                $merged_choices = array_merge(
                    $adult_choices,
                    $youth_choices,
                    $jetsters_choices
                );

                // Blank "no override" option at the top
                array_unshift($merged_choices, [
                    'text' => '',
                    'value' => '',
                    'isSelected' => false,
                ]);

                // Append Withdrawal option at the end
                $merged_choices[] = [
                    'text' => LR_WITHDRAWAL,
                    'value' => LR_WITHDRAWAL,
                    'isSelected' => false,
                ];

                // Assign back to override dropdown
                $override_meta->gravity_field->choices = $merged_choices;
            } catch (\Throwable $e) {
                error_log(
                    "Group Lesson Override sync error (suffix {$suffix}): " .
                    $e->getMessage()
                );
                continue;
            }
        }

        return $form;
    }



    private function alter_product_label($form)
    {
        $role = $this->get_role_attribute('pricing_tier');
        $pricing = $this->get_pricing();
        $session = $this->session;
        $fc = $session->fields;
        $remaining = $session->get_inventory_calculator()->calculate_remaining_capacity($fc);


        // Helper: map runtime field label into the pricing array key
        $normalize_label = function ($label) use ($pricing) {
            $label_lower = strtolower($label);

            if (strpos($label_lower, 'adult') !== false) {
                return 'adult';
            } elseif (strpos($label_lower, 'youth') !== false) {
                return 'youth';
            } elseif (strpos($label_lower, 'jetster') !== false) {
                return 'jetsters';
            }

            // fallback: try exact match
            return isset($pricing[$label]) ? $label : null;
        };

        foreach ($form['fields'] as $field) {
            if (!$field || $field->type !== 'product') {
                continue;
            }
            $group_key = $normalize_label($field->label);
            if (!$group_key || !isset($pricing[$group_key])) {
                continue;
            }

            $choices = $field->choices;
            foreach ($choices as $idx => $choice) {
                $lesson_key = $choice['value'];

                if (isset($pricing[$group_key]['choices'][$lesson_key])) {
                    $lesson_data = $pricing[$group_key]['choices'][$lesson_key];

                    // role-specific price
                    if (isset($lesson_data[$role])) {
                        $new_price = $lesson_data[$role];
                        $choices[$idx]['price'] = $new_price;
                    } else {
                        continue;
                    }

                    // label with price
                    $new_label = ($new_price > 0)
                        ? sprintf('%s — $%0.2f', $lesson_data['label'], $new_price)
                        : $lesson_data['label'];

                    // capacity
                    $lesson_key = strtolower($group_key . ' - ' . $lesson_key);
                    if (isset($remaining[$lesson_key])) {
                        $stats = $remaining[$lesson_key];
                        $new_label .= $stats['remaining'] > 0
                            ? sprintf(' (%d left)', $stats['remaining'])
                            : ' (Sold Out)';
                    } elseif (isset($lesson_data['limit'])) {
                        $new_label .= sprintf(' (Max %d)', $lesson_data['limit']);
                    }

                    $choices[$idx]['text'] = $new_label;
                }
            }
            $field->choices = $choices;
        }

        return $form;
    }



    // ============================================================================================================================
    //
    //  ORDER SUMMARY
    //
    //    Populate the order_summary HTML field with a table of student registrations.
    //
    // ============================================================================================================================
    protected function populate_order_summary($form)
    {
        error_log('populate_order_summary for GravityLessonRegistration');

        $session = $this->session;
        $fc = $session->fields;

        if (!$fc->has('order_summary')) {
            return $form;
        }

        // workaround for GF bug: ensure form currency is set
        if (empty($form['currency'])) {
            $form['currency'] = get_option('rg_gforms_currency', 'USD'); // fallback to GF default
        }

        $summary_field_id = $fc->fid('order_summary');
        $num_people = intval(rgpost("input_{$fc->fid('num_people')}"));

        // Grab GF product info (includes price)
        $product_info = \GFCommon::get_product_fields($form, $_POST);

        $rows_html = '';
        $row_num = 1;

        for ($i = 1; $i <= $num_people; $i++) {
            // --- Student Name ---
            $name_sn = $this->get_short_name_for_student_page($i, 'student_name');
            $name_fid = $fc->fid($name_sn);
            $first = rgpost("input_{$name_fid}_3");
            $last = rgpost("input_{$name_fid}_6");
            $student = trim("$first $last");

            // --- Age Group ---
            $age_group_sn = $this->get_short_name_for_student_page($i, 'age_group');
            $age_group = $fc->has($age_group_sn)
                ? rgpost("input_{$fc->fid($age_group_sn)}")
                : '';

            // --- Age ---
            $age_sn = $this->get_short_name_for_student_page($i, 'age');
            $age = $fc->has($age_sn)
                ? rgpost("input_{$fc->fid($age_sn)}")
                : '';

            // --- Lesson Group ---
            $lesson_group_sn = $this->get_short_name_for_student_page($i, 'lesson_group');
            $lesson_group = $fc->has($lesson_group_sn)
                ? rgpost("input_{$fc->fid($lesson_group_sn)}")
                : '';

            // --- Determine lesson + price ---
            $lesson = '';
            $price = '';

            if (!empty($lesson_group)) {
                $lesson_sn_map = static::LESSON_SN_MAP;

                if (isset($lesson_sn_map[$lesson_group])) {
                    $lesson_key = $this->get_short_name_for_student_page($i, $lesson_sn_map[$lesson_group]);

                    if (!empty($lesson_key) && $fc->has($lesson_key)) {
                        $fid = $fc->fid($lesson_key);
                        $lesson_value = rgpost("input_{$fid}");

                        if (!empty($lesson_value)) {
                            $lesson = $lesson_value;

                            // Pull price from GF product info
                            if (isset($product_info['products'][$fid])) {
                                $price = rgar($product_info['products'][$fid], 'price');
                            }

                            // Fallback: parse from "Label|Price"
                            if (empty($price) && strpos($lesson, '|') !== false) {
                                [$lesson, $price] = explode('|', $lesson, 2);
                            }
                        }
                    }
                }
            }

            // --- Append row (submitted values, so escape them) ---
            [$student, $age_group, $age, $lesson_group, $lesson, $price] = array_map(
                static fn($value) => esc_html(is_scalar($value) ? (string) $value : ''),
                [$student, $age_group, $age, $lesson_group, $lesson, $price]
            );
            $rows_html .= "<tr>
                <td style='border:1px solid #ccc; padding:6px;'>{$row_num}</td>
                <td style='border:1px solid #ccc; padding:6px;'>{$student}</td>
                <td style='border:1px solid #ccc; padding:6px;'>{$age_group}</td>
                <td style='border:1px solid #ccc; padding:6px;'>{$age}</td>
                <td style='border:1px solid #ccc; padding:6px;'>{$lesson_group}</td>
                <td style='border:1px solid #ccc; padding:6px;'>{$lesson}</td>
                <td style='border:1px solid #ccc; padding:6px;'>{$price}</td>
            </tr>";


            $row_num++;
        }

        // --- Build final table ---
        $table_html = "
            <table class='order-summary' style='border:1px solid #ccc; border-collapse:collapse; width:100%;'>
            <thead>
                <tr>
                <th style='border:1px solid #ccc; padding:6px;'>#</th>
                <th style='border:1px solid #ccc; padding:6px;'>Student</th>
                <th style='border:1px solid #ccc; padding:6px;'>Age Group</th>
                <th style='border:1px solid #ccc; padding:6px;'>Age</th>
                <th style='border:1px solid #ccc; padding:6px;'>Lesson Group</th>
                <th style='border:1px solid #ccc; padding:6px;'>Lesson</th>
                <th style='border:1px solid #ccc; padding:6px;'>Price</th>
                </tr>
            </thead>
            <tbody>
                {$rows_html}
            </tbody>
            </table>";


        // Replace summary field content
        $fc->bind($form);
        $summary_meta = $fc->by_field_id($summary_field_id);
        if ($summary_meta && $summary_meta->gravity_field) {
            $summary_meta->gravity_field->content = $table_html;
        }

        return $form;
    }




    // ============================================================================================================================
    //
    //  HYGIENE RULES
    //
    // ============================================================================================================================

    private function store_role_attribute($form): void
    {
        $fc = $this->session->fields;
        $membership = $this->get_role_attribute('membership');

        if ($fc->has('membership_type')) {
            $role_field_id = $fc->fid('membership_type');
            $_POST["input_{$role_field_id}"] = $membership; // pre-fill the form field
            error_log("Storing role attribute: {$membership}");
        }
    }

    private function hygiene_post_data($form): void
    {
        $this->hygiene_group_lesson_choice($form);
        $this->hygiene_unused_pages($form);
    }


    private function hygiene_group_lesson_choice($form)
    {
        $fc = $this->session->fields;

        // Get num_people value
        $num_people_field_id = $fc->fid('num_people');
        $num_people = max(1, intval(rgpost("input_{$num_people_field_id}")));

        for ($i = 1; $i <= $num_people; $i++) {
            $suffix = ($i === 1) ? '' : "_{$i}";

            try {
                $adult_field_id = $fc->fid("adult_group_lesson{$suffix}") ?: null;
                $youth_field_id = $fc->fid("youth_group_lesson{$suffix}") ?: null;
                $jetsters_field_id = $fc->fid("jetsters_group_lesson{$suffix}") ?: null;

                if (!$adult_field_id || !$youth_field_id || !$jetsters_field_id) {
                    throw new \Exception("Missing group lesson field mapping for suffix {$suffix}");
                }

                $adult_value = trim(rgpost("input_{$adult_field_id}"));
                $youth_value = trim(rgpost("input_{$youth_field_id}"));
                $jetsters_value = trim(rgpost("input_{$jetsters_field_id}"));

                // Determine selected group type
                if ($adult_value === 'Adult Group') {
                    $_POST["input_{$youth_field_id}"] = '';
                    $_POST["input_{$jetsters_field_id}"] = '';
                } elseif ($youth_value === 'Youth Group') {
                    $_POST["input_{$adult_field_id}"] = '';
                    $_POST["input_{$jetsters_field_id}"] = '';
                } elseif ($jetsters_value === 'Jetsters Group') {
                    $_POST["input_{$adult_field_id}"] = '';
                    $_POST["input_{$youth_field_id}"] = '';
                }
                // If none selected → do nothing (all remain '' by default)

            } catch (\Throwable $e) {
                error_log("Group Lesson Hygiene error (student {$i}): " . $e->getMessage());
                continue;
            }
        }
    }


    private function hygiene_unused_pages($form)
    {
        $fc = $this->session->fields;
        $fc->bind($form);

        // Ensure num_people is at least 1
        $num_people_field_id = $fc->fid('num_people');
        $num_people = max(1, intval(rgpost("input_{$num_people_field_id}")));

        // First unused page starts at num_people + 2
        $first_unused_page = $num_people + 2;
        $last_page = 7;

        foreach ($fc->all() as $key => $field) {
            $page_str = $field->page_name ?: null;
            if ($page_str) {
                $page_num = intval(str_replace('page', '', $page_str));

                if ($page_num >= $first_unused_page && $page_num <= $last_page) {
                    $input_id = "input_{$field->field_id}";
                    if (isset($_POST[$input_id])) {
                        $default_value = $field->gravity_field->defaultValue ?? '';
                        $_POST[$input_id] = $default_value;
                    }
                }
            }
        }
    }


    // ============================================================================================================================
    //
    //   VALIDATION RULES
    //
    // ============================================================================================================================



    /**
     * Validate lesson capacity during form submission
     *
     * @param array $validation_result
     * @return array
     */
    private function validate_lesson_capacity(array $validation_result): array
    {
        $form = $validation_result['form'];
        $session = $this->session;

        // Build meta (your fields map)
        $fc = $session->fields;

        // Get remaining capacity for all lessons (keys already lowercase)
        $remaining = $session->get_inventory_calculator()->calculate_remaining_capacity($fc);

        // Step 1: collect requested quantities across all product fields
        $requested = [];

        foreach ($form['fields'] as &$field) {
            if ($field->type !== 'product') {
                continue;
            }

            $field_id = (string) $field->id;
            $raw_value = rgpost("input_{$field_id}");
            if (empty($raw_value)) {
                continue;
            }

            // Parse product choice ("LessonName|Price")
            $parts = explode('|', $raw_value);
            $lesson_name = trim($parts[0] ?? '');

            // Quantity input (defaults to 1 if not present)
            $quantity = (int) rgpost("input_{$field_id}.3");
            if ($quantity <= 0) {
                $quantity = 1;
            }

            // Determine prefix from field label
            $field_label_lower = strtolower($field->label);
            if (strpos($field_label_lower, 'adult') !== false) {
                $prefix = 'adult - ';
            } elseif (strpos($field_label_lower, 'youth') !== false) {
                $prefix = 'youth - ';
            } elseif (strpos($field_label_lower, 'jetster') !== false) {
                $prefix = 'jetsters - ';
            } else {
                $prefix = '';
            }

            // Build lowercase lesson key
            $lesson_key = strtolower($prefix . $lesson_name);

            if (!isset($requested[$lesson_key])) {
                $requested[$lesson_key] = 0;
            }
            $requested[$lesson_key] += $quantity;
        }

        // Step 2: validate totals against capacity
        foreach ($form['fields'] as &$field) {
            if ($field->type !== 'product') {
                continue;
            }

            $field_id = (string) $field->id;
            $raw_value = rgpost("input_{$field_id}");
            if (empty($raw_value)) {
                continue;
            }

            $parts = explode('|', $raw_value);
            $lesson_name = trim($parts[0] ?? '');

            // Determine prefix from field label
            $field_label_lower = strtolower($field->label);
            if (strpos($field_label_lower, 'adult') !== false) {
                $prefix = 'adult - ';
            } elseif (strpos($field_label_lower, 'youth') !== false) {
                $prefix = 'youth - ';
            } elseif (strpos($field_label_lower, 'jetster') !== false) {
                $prefix = 'jetsters - ';
            } else {
                $prefix = '';
            }

            $lesson_key = strtolower($prefix . $lesson_name);

            if (isset($remaining[$lesson_key])) {
                $stats = $remaining[$lesson_key];
                $total_requested = $requested[$lesson_key] ?? 0;
                $after_this_submission = $stats['remaining'] - $total_requested;

                if ($after_this_submission < 0) {
                    $validation_result['is_valid'] = false;

                    // Mark this field invalid
                    $field->failed_validation = true;
                    $field->validation_message =
                        sprintf(
                            'Sorry, "%s" only has %d spot(s) remaining. You requested %d.',
                            $prefix . $lesson_name,
                            $stats['remaining'],
                            $total_requested
                        );
                }
            }
        }

        $validation_result['form'] = $form;
        return $validation_result;
    }





    /**
     * Entrypoint:
     * Validate all post data for the form.
     */
    private function validate_post_data($validation_result)
    {
        $fc = $this->session->fields;
        $fc->bind($validation_result['form']);

        $source_page = $this->get_source_page_number($validation_result['form']);
        $target_page = $this->get_target_page_number($validation_result['form']);

        // Gravity Forms does not validate when the user pages backwards, so
        // neither may these rules.
        if ($source_page > 0 && $target_page > 0 && $target_page < $source_page) {
            return $validation_result;
        }

        $num_people_field_id = $fc->fid('num_people');
        $member_field_id = $fc->fid('member_name');
        $num_people = intval(rgpost("input_{$num_people_field_id}"));

        // --------------------------------------------------------------------
        // Rule 8: Validate membership authorization (eligibility to register)
        // --------------------------------------------------------------------
        $validation_result = $this->validate_membership_authorization(
            $validation_result,
            $fc,
            $member_field_id
        );

        // If user not authorized, stop further validation
        if ($validation_result['is_valid'] === false) {
            return $validation_result;
        }

        // --------------------------------------------------------------------
        // Rule 1: Validate number of people (1–max_group_size)
        // --------------------------------------------------------------------
        $validation_result = $this->validate_num_people(
            $validation_result,
            $fc,
            $num_people,
            $num_people_field_id
        );

        // --------------------------------------------------------------------
        // Per-student validations (Rules 2–7)
        // --------------------------------------------------------------------
        for ($i = 1; $i <= $num_people; $i++) {
            $validation_result = $this->validate_student($validation_result, $fc, $i, $source_page);
        }

        return $validation_result;
    }


    /**
     * Wrapper:
     * Run all per-student validation rules for a given student index.
     */
    private function validate_student($validation_result, $fc, $i, $source_page = 0)
    {
        // Each student occupies its own page. Until that page has actually been
        // submitted its inputs are absent from POST, and validating them would
        // report empty required fields the user has never been shown.
        if (!$this->is_student_page_submitted($fc, $i, $source_page)) {
            return $validation_result;
        }

        // Rule (Name required)
        $validation_result = $this->validate_student_name($validation_result, $fc, $i);

        // Lookups
        $age_group_sn = $this->get_short_name_for_student_page($i, 'age_group');
        $age_sn = $this->get_short_name_for_student_page($i, 'student_age');
        $lesson_group_sn = $this->get_short_name_for_student_page($i, 'lesson_group');
        $birth_date_sn = $this->get_short_name_for_student_page($i, 'birth_date');
        $level_sn = $this->get_short_name_for_student_page($i, 'ability_level');

        $age_group_field = $fc->by_short_name($age_group_sn);
        $age_field = $fc->by_short_name($age_sn);
        $lesson_group_field = $fc->by_short_name($lesson_group_sn);
        $birth_date_field = $fc->by_short_name($birth_date_sn);
        $level_field = $fc->by_short_name($level_sn);

        $age_group = $age_group_field ? rgpost("input_{$age_group_field->field_id}") : '';
        $age = $age_field ? intval(rgpost("input_{$age_field->field_id}")) : 0;
        $lesson_group = $lesson_group_field ? rgpost("input_{$lesson_group_field->field_id}") : '';
        $birth_date = $birth_date_field ? rgpost("input_{$birth_date_field->field_id}") : '';
        $level = $level_field ? intval(rgpost("input_{$level_field->field_id}")) : 0;

        // Now resolve lesson name field after lesson_group is known
        $lesson_name_sn = isset(static::LESSON_SN_MAP[$lesson_group])
            ? $this->get_short_name_for_student_page($i, static::LESSON_SN_MAP[$lesson_group])
            : null;
        $lesson_name_field = $lesson_name_sn ? $fc->by_short_name($lesson_name_sn) : null;
        $lesson_name = $lesson_name_field ? rgpost("input_{$lesson_name_field->field_id}") : '';

        // Rule 2: Age group + birthdate + format check
        $validation_result = $this->validate_youth_requirements(
            $validation_result,
            $age_group,
            $age,
            $age_field,
            $birth_date,
            $birth_date_field
        );

        // Rules 3–5: Lesson group restrictions
        $validation_result = $this->validate_lesson_group(
            $validation_result,
            $lesson_group,
            $lesson_group_field,
            $age_group,
            $age
        );

        // Rule 6: Ensure a lesson is selected for chosen group type
        $validation_result = $this->validate_lesson_required(
            $validation_result,
            $fc,
            $i,
            $lesson_group
        );

        // Rule 7: Validate Boomers lesson requires level >= 4
        $validation_result = $this->validate_student_level(
            $validation_result,
            $lesson_name,
            $level,
            $level_field
        );

        return $validation_result;
    }


    /**
     * Rule 1:
     * Validate that num_people is between 1 and 6.
     */
    private function validate_num_people($validation_result, $fc, $num_people, $num_people_field_id)
    {
        $max_group_size = (int) $this->get_role_attribute('max_group_size');
        $membership = $this->get_role_attribute('membership');

        // Only check range if user is authorized
        if ($max_group_size > 0) {
            if ($num_people < 1 || $num_people > $max_group_size) {
                $validation_result['is_valid'] = false;

                $gf = $fc->by_field_id($num_people_field_id);
                if ($gf && $gf->gravity_field) {
                    $gf->gravity_field->failed_validation = true;
                    $gf->gravity_field->validation_message =
                        "Number of people for $membership must be between 1 and $max_group_size.";
                }

                error_log("[LR] Validation failed: num_people=$num_people exceeds max=$max_group_size for $membership");
            }
        }

        return $validation_result;
    }

    /* Rule 8:
     * Validate membership authorization to register.
     */
    private function validate_membership_authorization($validation_result, $fc, $member_field_id)
    {
        $max_group_size = (int) $this->get_role_attribute('max_group_size');
        $membership = $this->get_role_attribute('membership');
        $matched_role = $this->get_role_attribute('matched_role');

        // --- Case: Not authorized to register
        if ($max_group_size === 0 || $matched_role === 'none') {
            $validation_result['is_valid'] = false;

            $gf = $fc->by_field_id($member_field_id);
            if ($gf && $gf->gravity_field) {
                $gf->gravity_field->failed_validation = true;
                $gf->gravity_field->validation_message =
                    "Sorry, your account ($membership) is not eligible to register for this class. "
                    . "Please log in with a valid SKIBACS member or instructor account.";
            }

            error_log("[LR] Registration blocked: invalid membership ($membership, matched_role=$matched_role)");
        }

        return $validation_result;
    }



    /**
     * Basic Requirement:
     * Validate that each student has a full name (first + last).
     */
    private function validate_student_name($validation_result, $fc, $i)
    {
        $name_sn = $this->get_short_name_for_student_page($i, 'student_name');
        $name_field = $fc->by_short_name($name_sn);
        $name_fid = $name_field->field_id;
        $first = rgpost("input_{$name_fid}_3");
        $last = rgpost("input_{$name_fid}_6");

        if (empty($first) || empty($last)) {
            $validation_result['is_valid'] = false;
            if ($name_field->gravity_field) {
                $name_field->gravity_field->failed_validation = true;
                $name_field->gravity_field->validation_message = 'Please enter the full name of each student.';
            }
        }
        return $validation_result;
    }

    /**
     * Rule 2:
     * For "17 years or younger", student must enter birth date (year + month) and age.
     */
    private function validate_youth_requirements($validation_result, $age_group, $age, $age_field, $birth_date, $birth_date_field)
    {
        if ($age_group === '17 years or younger') {
            // Check required fields
            if ($age <= 0 || empty($birth_date)) {
                $validation_result['is_valid'] = false;

                if ($age_field && $age_field->gravity_field) {
                    $age_field->gravity_field->failed_validation = true;
                    $age_field->gravity_field->validation_message = 'For students 17 years or younger, please enter a valid age.';
                }
                if ($birth_date_field && $birth_date_field->gravity_field) {
                    $birth_date_field->gravity_field->failed_validation = true;
                    $birth_date_field->gravity_field->validation_message = 'For students 17 years or younger, please enter birth date (year and month).';
                }
            }

            // Check format MM/YYYY
            if (!empty($birth_date) && !preg_match('/^(0[1-9]|1[0-2])\/\d{4}$/', $birth_date)) {
                $validation_result['is_valid'] = false;
                if ($birth_date_field && $birth_date_field->gravity_field) {
                    $birth_date_field->gravity_field->failed_validation = true;
                    $birth_date_field->gravity_field->validation_message = 'Birth date must be in the format MM/YYYY for students 17 years or younger.';
                }
            }
        }

        return $validation_result;
    }


    /**
     * Rules 3–5:
     * Validate lesson group restrictions based on age group + age.
     *
     * - Rule 3: For "18 years and older", cannot select Youth or Jetsters group.
     * - Rule 4: For "17 years or younger" and age 15–17, must select Youth or Adult group.
     * - Rule 5: For "17 years or younger", Jetsters only allowed if age is 5 or 6.
     */
    private function validate_lesson_group($validation_result, $lesson_group, $lesson_group_field, $age_group, $age)
    {
        if (!$lesson_group_field || !$lesson_group_field->gravity_field) {
            return $validation_result;
        }
        $gf = $lesson_group_field->gravity_field;

        // Rule 3
        if ($age_group === '18 years and older') {
            if ($lesson_group === 'Youth Group' || $lesson_group === 'Jetsters Group') {
                $validation_result['is_valid'] = false;
                $gf->failed_validation = true;
                $gf->validation_message = 'Students 18 years and older cannot register for Youth or Jetsters group lessons.';
            }
        }

        if ($age_group === '17 years or younger') {
            // Rule 4
            if ($age >= 15 && $age <= 17) {
                if ($lesson_group !== 'Youth Group' && $lesson_group !== 'Adult Group') {
                    $validation_result['is_valid'] = false;
                    $gf->failed_validation = true;
                    $gf->validation_message = 'Students aged 15–17 must register for either Youth or Adult group lessons.';
                }
            }

            // Rule 5
            if ($age > 6 && $age < 15) {
                if ($lesson_group === 'Jetsters Group') {
                    $validation_result['is_valid'] = false;
                    $gf->failed_validation = true;
                    $gf->validation_message = 'Jetsters classes are only available for students aged 5–6.';
                } elseif ($lesson_group === 'Adult Group') {
                    $validation_result['is_valid'] = false;
                    $gf->failed_validation = true;
                    $gf->validation_message = 'Adult classes are not available for students aged less than 15.';
                }
            }

            // Rule 5b
            if ($age >= 5 && $age <= 6) {
                if ($lesson_group !== 'Jetsters Group') {
                    $validation_result['is_valid'] = false;
                    $gf->failed_validation = true;
                    $gf->validation_message = 'Students aged 5–6 must register for Jetsters group lessons.';
                }
            }
        }


        return $validation_result;
    }

    /**
     * Rule 6:
     * For a chosen lesson group type, ensure the corresponding lesson is selected.
     */
    private function validate_lesson_required($validation_result, $fc, $i, $lesson_group)
    {
        if (empty($lesson_group)) {
            return $validation_result; // nothing selected → skip
        }

        // Map lesson group type to short_name key
        $group_map = [
            'Adult Group' => 'adult_group_lesson',
            'Youth Group' => 'youth_group_lesson',
            'Jetsters Group' => 'jetsters_group_lesson',
        ];

        if (!isset($group_map[$lesson_group])) {
            return $validation_result; // unknown group
        }

        // Lookup correct lesson field
        $lesson_sn = $this->get_short_name_for_student_page($i, $group_map[$lesson_group]);
        $lesson_field = $fc->by_short_name($lesson_sn);

        if ($lesson_field) {
            $fid = $lesson_field->field_id;
            $lesson_value = rgpost("input_{$fid}");

            // Split value|price and check only value part
            $parts = explode('|', $lesson_value, 2);
            $selected_value = trim($parts[0] ?? '');

            if ($selected_value === '') {
                $validation_result['is_valid'] = false;
                if ($lesson_field->gravity_field) {
                    $lesson_field->gravity_field->failed_validation = true;
                    $lesson_field->gravity_field->validation_message = "Please select a lesson for {$lesson_group}.";
                }
            }
        }

        return $validation_result;
    }

    private function validate_student_level($validation_result, $lesson_name, $level, $level_field)
    {
        if (!empty($lesson_name) && stripos($lesson_name, 'boomers') !== false) {
            if ($level < 4) {
                $validation_result['is_valid'] = false;
                if ($level_field && $level_field->gravity_field) {
                    $level_field->gravity_field->failed_validation = true;
                    $level_field->gravity_field->validation_message =
                        'For Boomers lessons, the minimum level requirement is Level 4.';
                }
            }
        }
        return $validation_result;
    }




    /**
     * Confirmation filter:
     * Replace {short-name} tokens in the confirmation text
     * with the values from the submitted entry.
     */
    private function replace_variables($message, $form, $entry)
    {
        $fc = $this->session->fields;

        // If message is not a string, don't try regex
        if (!is_string($message)) {
            return $message;
        }

        // Step 1: Find all {short-name} placeholders in the confirmation text
        preg_match_all('/\{([a-zA-Z0-9\-_]+)\}/', $message, $matches);
        $placeholders = $matches[1] ?? [];

        if (empty($placeholders)) {
            return $message; // nothing to replace
        }

        // Step 2: Build replacement map
        $replacements = [];

        foreach ($placeholders as $short_name) {
            if ($short_name === 'confirmation_number') {
                // Build confirmation number = last name + entry_id
                $last_name = '';
                if ($fc->has('last_name')) {
                    $last_name = rgar($entry, $fc->fid('last_name'));
                }
                $entry_id = rgar($entry, 'id');
                $replacements['{confirmation_number}'] = esc_html(trim((string) $last_name)) . '-' . $entry_id;
                continue;
            }

            if (!$fc->has($short_name)) {
                continue; // skip unknown short names
            }

            $field_id = $fc->fid($short_name);
            $value = rgar($entry, $field_id);

            // Handle multi-input fields (like Name)
            if (is_array($value)) {
                $value = implode(' ', array_filter($value));
            }

            $replacements['{' . $short_name . '}'] = esc_html((string) $value);
        }

        // Step 3: Replace using strtr
        if (!empty($replacements)) {
            $message = strtr($message, $replacements);
        }

        return $message;
    }


    public function handle_post_submission($entry, $form)
    {
        error_log('handle_post_submission for GravityLessonRegistration');

        $db = $this->session->get_database_manager();
        $form_id = $this->form_id;
        $entry_id = rgar($entry, 'id');

        // Extract member_name (First + Last)
        $member_name = '';
        $fc = $this->session->fields;

        if ($fc->has('member_name')) {
            $fid = $fc->fid('member_name');
            $member_first = trim($entry["{$fid}.3"] ?? '');
            $member_last = trim($entry["{$fid}.6"] ?? '');
            $member_name = trim("{$member_first} {$member_last}");
        }

        if ($db) {
            $db->log_into_journal(
                $form_id,
                'lesson_registration.submit',
                "entry:$entry_id",
                [
                    'form_id' => $form_id,
                    'entry_id' => $entry_id,
                    'member_name' => $member_name,
                ]
            );
        }
    }



    /**
     * gform_after_update_entry callback (Entry Detail page updates)
     *
     * @param array $form            Form Object
     * @param int   $entry_id        Entry ID
     * @param array $original_entry  Entry Object (before update)
     */
    public function handle_post_update($form, $entry_id, $original_entry): void
    {
        error_log('handle_post_update for GravityLessonRegistration');

        $db = $this->session->get_database_manager();
        if (!$db) {
            return;
        }

        $form_id = (int) $this->form_id;
        $entry_id = (int) $entry_id;

        if ($entry_id <= 0 || !is_array($original_entry)) {
            return;
        }

        // Fetch UPDATED entry per gform_after_update_entry docs
        $entry = \GFAPI::get_entry($entry_id);
        if (is_wp_error($entry) || !is_array($entry)) {
            return;
        }

        // Member name (from UPDATED entry) using your meta map
        $fc = $this->session->fields;
        $member_name = '';
        if ($fc->has('member_name')) {
            $fid = (string) $fc->fid('member_name');
            $first = trim((string) ($entry["{$fid}.3"] ?? ''));
            $last = trim((string) ($entry["{$fid}.6"] ?? ''));
            $member_name = trim($first . ' ' . $last);

            // fallback if the form stores a single string for name
            if ($member_name === '' && isset($entry[$fid])) {
                $member_name = trim((string) $entry[$fid]);
            }
        }

        // Labeled diffs
        $changes = $this->diff_entries_full_labeled($original_entry, $entry);

        $db->log_into_journal(
            $form_id,
            'lesson_registration.update',
            "entry:$entry_id",
            [
                'form_id' => $form_id,
                'entry_id' => $entry_id,
                'member_name' => $member_name,
                'changes' => $changes,
            ]
        );
    }

    private function diff_entries_full_labeled(array $old, array $new): array
    {
        // Build field_id => label map from fields metadata
        $label_map = [];
        $fc = $this->session->fields;
        foreach ($fc->all() as $logical_key => $m) {
            if ($m->field_id && $m->label !== '') {
                $label_map[(string) $m->field_id] = $m->label;
            }
        }

        $ignore_keys = [
            'id',
            'date_created',
            'date_updated',
            'ip',
            'source_url',
            'user_agent',
            'payment_status',
            'payment_date',
            'payment_amount',
        ];

        $is_field_key = static function ($k): bool {
            return is_string($k) && preg_match('/^\d+(\.\d+)?$/', $k);
        };

        $all_keys = array_unique(array_merge(array_keys($old), array_keys($new)));
        $changes = [];

        foreach ($all_keys as $key) {
            if (in_array($key, $ignore_keys, true)) {
                continue;
            }
            $key = (string) $key;
            if (!$is_field_key($key)) {
                continue;
            }

            $old_value = $old[$key] ?? null;
            $new_value = $new[$key] ?? null;

            // Normalize arrays
            $old_norm = is_array($old_value)
                ? array_values(array_filter($old_value, static fn($v) => $v !== '' && $v !== null))
                : (string) $old_value;

            $new_norm = is_array($new_value)
                ? array_values(array_filter($new_value, static fn($v) => $v !== '' && $v !== null))
                : (string) $new_value;

            if ($old_norm === $new_norm) {
                continue;
            }

            // Resolve label (inline; supports sub-inputs like 96.3)
            $label = '';
            if (strpos($key, '.') !== false) {
                [$base, $input] = explode('.', $key, 2);
                $base_label = $label_map[$base] ?? "Field {$base}";

                // Name sub-input hint
                $suffix = '';
                if ($input === '3')
                    $suffix = 'First';
                elseif ($input === '6')
                    $suffix = 'Last';

                $label = $suffix ? "{$base_label} ({$suffix})" : "{$base_label} ({$input})";
            } else {
                $label = $label_map[$key] ?? "Field {$key}";
            }

            $changes[] = [
                'key' => $key,   // keep raw key for debugging
                'label' => $label, // human label
                'old' => $old_value,
                'new' => $new_value,
            ];
        }

        return $changes;
    }



    public function handle_entry_deletion($entry_id)
    {
        error_log('handle_entry_deletion for GravityLessonRegistration');

        $db = $this->session->get_database_manager();
        $form_id = $this->form_id;

        // Load entry before deletion
        $entry = GFAPI::get_entry($entry_id);

        $member_name = '';
        $fc = $this->session->fields;

        if (!is_wp_error($entry) && $fc->has('member_name')) {
            $fid = $fc->fid('member_name');
            $member_first = trim($entry["{$fid}.3"] ?? '');
            $member_last = trim($entry["{$fid}.6"] ?? '');
            $member_name = trim("{$member_first} {$member_last}");
        }

        if ($db) {
            $db->log_into_journal(
                $form_id,
                'lesson_registration.delete',
                "entry:$entry_id",
                [
                    'form_id' => $form_id,
                    'entry_id' => $entry_id,
                    'member_name' => $member_name,
                    'deleted' => true,
                ]
            );
        }
    }




    // ============================================================================================================================
    //
    //   ROLE
    //
    // ============================================================================================================================
    private $role_attributes = null;

    private function get_role_attribute(string $key)
    {
        if ($this->role_attributes === null) {
            $config = $this->get_config();
            $role_attributes_list = $config['role_attributes'] ?? [];

            $user = wp_get_current_user();

            // --- Log instructor capabilities (field 76)
            $capabilities = get_user_meta($user->ID, 'meta_skibacs_capabilities', true);
            $capabilities_string = is_array($capabilities) ? implode(',', $capabilities) : (string) $capabilities;
            error_log("[LR] Instructor Capabilities (field 76): $capabilities_string");

            // --- Membership roles (field 47)
            $membership = array_map('strtolower', (array) $user->roles);
            $membership_string = implode(',', $membership);
            error_log("[LR] Membership Type (field 47): $membership_string");

            // --- Determine intersection of user's roles and configured role_attributes
            $matched_roles = array_values(array_intersect($membership, array_keys($role_attributes_list)));

            if (!empty($matched_roles)) {
                // Sort by priority: instructor > member > guest
                $priority = ['instructor' => 1, 'member' => 2, 'guest' => 3];

                $selected_role = null;
                $selected_attr = null;
                $selected_rank = 99;
                $selected_size = -1;

                foreach ($matched_roles as $role_key) {
                    $attr = $role_attributes_list[$role_key] ?? [];
                    $tier = $attr['pricing_tier'] ?? 'guest';
                    $rank = $priority[$tier] ?? 99;
                    $size = (int) ($attr['max_group_size'] ?? 0);

                    // Choose highest priority; if tie, prefer larger max_group_size
                    if ($rank < $selected_rank || ($rank === $selected_rank && $size > $selected_size)) {
                        $selected_rank = $rank;
                        $selected_size = $size;
                        $selected_role = $role_key;
                        $selected_attr = $attr;
                    }
                }

                if ($selected_attr !== null) {
                    $this->role_attributes = $selected_attr + [
                        'membership' => $membership_string,
                        'matched_role' => $selected_role,
                    ];
                }
            }

            // --- Default to guest if no match found
            if ($this->role_attributes === null) {
                $this->role_attributes = [
                    'pricing_tier' => 'guest',
                    'max_group_size' => 0,
                    'membership' => $membership_string,
                    'matched_role' => 'none',
                ];
                error_log("[LR] Unknown membership type: $membership_string");
            }
        }

        return $this->role_attributes[$key] ?? null;
    }



    // ===========================================================================================================================
    //
    //   PRICING
    //
    // ============================================================================================================================
    private $pricing = null;
    private function get_pricing(): array
    {
        if ($this->pricing === null) {
            $this->pricing = $this->session->pricing;
        }
        return $this->pricing;
    }



    // ============================================================================================================================
    //
    //   HELPER FUNCTIONS
    //
    // ============================================================================================================================

    private function get_short_name_for_student_page(int $student_index, string $base): string
    {
        return $this->session->get_indexed_short_name($student_index, $base);
    }

    /**
     * Page the current submission was posted from. Gravity Forms sends this on
     * every page advance of a multi-page form; it is absent (0) for a
     * single-page submission, in which case every field is in play.
     */
    private function get_source_page_number($form): int
    {
        $form_id = intval($form['id'] ?? 0);
        return $form_id > 0 ? intval(rgpost("gform_source_page_number_{$form_id}")) : 0;
    }

    /**
     * Page the user is navigating to. A lower value than the source page means
     * the user pressed Previous.
     */
    private function get_target_page_number($form): int
    {
        $form_id = intval($form['id'] ?? 0);
        return $form_id > 0 ? intval(rgpost("gform_target_page_number_{$form_id}")) : 0;
    }

    /**
     * Page number a field lives on, derived from its configured page name
     * (e.g. "page3" → 3). Returns 0 when the field declares no page.
     */
    private function get_field_page_number($field): int
    {
        $page_str = ($field && $field->page_name) ? $field->page_name : '';
        return $page_str ? intval(str_replace('page', '', $page_str)) : 0;
    }

    /**
     * True once the page holding a student's inputs has been submitted. Fields
     * on pages the user has not reached yet must not raise errors.
     */
    private function is_student_page_submitted($fc, int $i, int $source_page): bool
    {
        if ($source_page <= 0) {
            return true;
        }

        // Any field belonging to this student identifies the student's page.
        foreach (['lesson_group', 'age_group', 'student_age', 'student_name'] as $base) {
            $field = $fc->by_short_name($this->get_short_name_for_student_page($i, $base));
            $page = $this->get_field_page_number($field);
            if ($page > 0) {
                return $page <= $source_page;
            }
        }

        return true;
    }



    const LESSON_SN_MAP = [
        'Adult Group' => 'adult_group_lesson',
        'Youth Group' => 'youth_group_lesson',
        'Jetsters Group' => 'jetsters_group_lesson',
    ];

}

?>