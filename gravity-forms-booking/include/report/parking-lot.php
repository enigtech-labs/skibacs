<?php
defined('ABSPATH') or exit;

/**
 * SKIBACS Parking Lot report, v1.5 (recorded requester in review notices).
 * Read-only; includes both arrival and departure days.
 */
class ParkingLotReport extends LodgeBaseReport
{
    private const HEADERS = ['First Name', 'Last Name', 'Cell Number', 'License Plate'];
    private $issues = [];
    private $review_contacts = [];
    private $entry_cache = [];
    private $matched_count = 0;

    public function get_data($start_date, $end_date): array
    {
        // Restrict access to administrators for the first release.
        if (!current_user_can('manage_options')) {
            wp_die('You are not authorized to view the parking report.', '', ['response' => 403]);
        }

        $this->issues = [];
        $this->review_contacts = [];
        $this->entry_cache = [];
        $this->matched_count = 0;
        $this->start_date = $start_date;
        $this->end_date = $end_date;
        if (!$this->valid_date($start_date) || !$this->valid_date($end_date) || $start_date > $end_date) {
            wp_die('Select a valid start date and end date.');
        }

        // Same lodge selection as Booking Reports, with validated integers.
        $raw_lodges = explode(',', (string) ($this->meta['lodge_id'] ?? '99,100'));
        $lodges = [];
        foreach ($raw_lodges as $raw) {
            $raw = trim($raw);
            if (!ctype_digit($raw) || (int) $raw < 1) {
                wp_die('Invalid lodge selection.');
            }
            $lodges[] = (int) $raw;
        }
        $lodges = array_values(array_unique($lodges));
        if (!$lodges) {
            wp_die('No lodge selected.');
        }

        global $wpdb;
        $manager = $this->session->get_lodge_room_inventory_manager();
        $table = $manager->get_reservation_journal_table();
        if (!preg_match('/^[A-Za-z0-9_]+$/D', $table)) {
            wp_die('Unexpected reservation table name.');
        }
        $placeholders = implode(',', array_fill(0, count($lodges), '%d'));

        // Do not join nightly inventory: a car can remain on departure day.
        // Cancellation is checked against the entire journal, not just the
        // requested dates; the inventory manager uses the same target ID.
        $sql = "SELECT r.id, r.lodge_id, r.arrival_date, r.departure_date,
                       r.requester_id, r.entry_id, r.note
                FROM `$table` r
                WHERE r.action = 'reserve'
                  AND r.lodge_id IN ($placeholders)
                  AND r.arrival_date <= %s
                  AND r.departure_date >= %s
                  AND NOT EXISTS (
                      SELECT 1 FROM `$table` c
                      WHERE c.action = 'cancel' AND c.target_id = r.id
                  )
                ORDER BY r.arrival_date, r.id";
        $args = array_merge($lodges, [$end_date, $start_date]);
        $records = $wpdb->get_results($wpdb->prepare($sql, $args), ARRAY_A);
        if (!is_array($records) || !empty($wpdb->last_error)) {
            wp_die('The parking report could not read reservation data. No CSV was created.');
        }

        $this->matched_count = count($records);
        $rows = [];
        foreach ($records as $record) {
            foreach ($this->extract_row_data($record) as $row) {
                $rows[] = $row;
            }
        }
        $result = $this->process_rows($rows);

        // If a name discrepancy is already covered by another warning,
        // its contact details will be displayed on that warning. Otherwise
        // flag it once, without changing or excluding the exported vehicle.
        $reviewed = [];
        foreach ($this->issues as $issue) {
            $reviewed[$issue['id']] = true;
            if ($issue['other_id'] !== null) {
                $reviewed[$issue['other_id']] = true;
            }
        }
        foreach ($this->review_contacts as $id => $contact) {
            if (!isset($reviewed[$id]) && $this->requester_name_differs($contact)) {
                $this->issue($id, 'Report contact and recorded requester have different names. Verify reservationist before sending.');
            }
        }
        return $result;
    }

    protected function extract_row_data(array $entry): array
    {
        $id = (int) $entry['id'];
        $note = json_decode((string) ($entry['note'] ?? ''), true);
        if (!is_array($note)) {
            $this->issue($id, 'Reservation note missing or unreadable.');
            $note = [];
        }
        $form_entry = $this->form_entry((int) ($entry['entry_id'] ?? 0));

        // The source reservation is the journal; flag uncertainty about a
        // payment or booking record rather than silently omit a possible car.
        if (!$form_entry) {
            $this->issue($id, 'No linked Gravity Forms entry found; verify contact and reservation.');
        } else {
            $status = strtolower(trim((string) ($form_entry['status'] ?? '')));
            $payment = strtolower(trim((string) ($form_entry['payment_status'] ?? '')));
            if (in_array($status, ['trash', 'spam'], true)) {
                $this->issue($id, 'Linked form entry is marked ' . $status . '; verify this active journal reservation.');
            }
            $booking_status = strtolower(trim((string) ($form_entry['24'] ?? '')));
            if (in_array($booking_status, ['cancelled', 'canceled'], true)) {
                $this->issue($id, 'Form field 24 says cancelled but journal remains active; verify and reconcile before sending.');
            }
            if ($booking_status === 'failed') {
                $this->issue($id, 'Form booking status says failed; verify this active journal reservation.');
            }
            if (in_array($payment, ['failed', 'refunded', 'voided', 'pending', 'processing', 'cancelled', 'canceled'], true)) {
                $this->issue($id, 'Payment status is ' . $payment . '; verify before sending.');
            }
        }

        [$first, $last, $requester_details] = $this->reservation_name($entry, $form_entry);
        // Use the journal's saved contact and vehicle information, exactly
        // as Reservation Detail does. Do not guess missing fields from
        // unrelated group forms or a different season's field IDs.
        $raw_phone = $note['phone'] ?? '';
        $phone = $this->clean_phone($raw_phone);
        // Store review-only details even if a plate or contact is incomplete.
        // Earlier warnings (such as a missing form entry) are formatted after
        // all contacts are collected, so they also receive this information.
        $this->review_contacts[$id] = [
            'name' => trim($first . ' ' . $last),
            'phone' => $phone,
            'raw_phone' => is_scalar($raw_phone) ? trim((string) $raw_phone) : '',
            'requester_name' => $requester_details['name'],
            'requester_login' => $requester_details['login'],
        ];
        $plate_value = $note['license_plate'] ?? '';
        $plate_value = is_scalar($plate_value) ? (string) $plate_value : '';
        $plates = preg_split('/[,;\r\n]+/', $plate_value, -1, PREG_SPLIT_NO_EMPTY);
        $plates = array_values(array_filter(array_map(function ($p) {
            return strtoupper(trim($p));
        }, $plates ?: []), function ($p) {
            return $p !== '';
        }));

        if (!$plates) {
            $this->issue($id, 'No license plate recorded; add manually if a vehicle is expected.');
            return [];
        }
        if ($first === '' || $last === '' || $phone === '') {
            $this->issue($id, 'Missing or invalid name/phone; the plate will be kept in the preview but omitted from CSV until corrected.');
        }

        $rows = [];
        foreach (array_unique($plates) as $plate) {
            // Accept alphanumeric plates with spaces or dashes. Any unusual
            // format must be checked by the operator; never invent a plate.
            if (!preg_match('/^[A-Z0-9][A-Z0-9 -]*$/D', $plate)) {
                $this->issue($id, 'Unrecognized plate format: ' . $plate . '. Check and enter manually.');
                continue;
            }
            $rows[] = [
                'First Name' => $first,
                'Last Name' => $last,
                'Cell Number' => $phone,
                'License Plate' => $plate,
                '_journal_id' => $id,
            ];
        }
        return $rows;
    }

    protected function process_rows(array $rows): array
    {
        $vehicles = [];
        foreach ($rows as $row) {
            // Spaces/dashes used to format a plate do not make it a second car.
            // No state field exists in the requested export, so conflicts are
            // explicitly flagged rather than claiming the plates are identical.
            $key = str_replace([' ', '-'], '', $row['License Plate']);
            if (!isset($vehicles[$key])) {
                $vehicles[$key] = $row;
                continue;
            }
            $old = $vehicles[$key];
            if ($old['First Name'] !== $row['First Name'] ||
                $old['Last Name'] !== $row['Last Name'] ||
                $old['Cell Number'] !== $row['Cell Number']) {
                $this->issue($row['_journal_id'], 'Duplicate plate ' . $row['License Plate'] .
                    ' has different contact details. Verify identity before sending.', $old['_journal_id']);
            }
            // Prefer a complete record; otherwise keep first chronological one.
            if (!$this->complete($old) && $this->complete($row)) {
                $vehicles[$key] = $row;
            }
        }
        $result = array_values($vehicles);
        usort($result, function ($a, $b) {
            return strcmp($a['License Plate'], $b['License Plate']);
        });
        return $result;
    }

    private function valid_date($value): bool
    {
        if (!is_string($value)) {
            return false;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value;
    }

    private function issue($id, $message, $other_id = null): void
    {
        $issue = [
            'id' => (int) $id,
            'message' => $message,
            'other_id' => $other_id === null ? null : (int) $other_id,
        ];
        if (!in_array($issue, $this->issues, true)) {
            $this->issues[] = $issue;
        }
    }

    private function review_contact($id): string
    {
        $contact = $this->review_contacts[(int) $id] ?? [];
        $name = $contact['name'] ?? '';
        $phone = $contact['phone'] ?? '';
        $raw_phone = $contact['raw_phone'] ?? '';
        if ($name === '') {
            $name = 'Name unavailable';
        }
        if ($phone !== '') {
            $phone = '(' . substr($phone, 0, 3) . ') ' . substr($phone, 3, 3) . '-' . substr($phone, 6);
        } elseif ($raw_phone !== '') {
            $phone = 'Phone as entered: ' . preg_replace('/[\x00-\x1f\x7f]+/', ' ', $raw_phone) . ' (invalid format)';
        } else {
            $phone = 'Phone unavailable';
        }
        $line = 'Journal #' . (int) $id . ' — ' . $name;
        $requester_name = $contact['requester_name'] ?? '';
        $requester_login = $contact['requester_login'] ?? '';
        if ($requester_name !== '' && ($this->requester_name_differs($contact) || ($contact['name'] ?? '') === '')) {
            $line = 'Journal #' . (int) $id . ' — Report contact: ' . $name .
                ' | Recorded requester: ' . $requester_name;
        } elseif ($requester_name === '' && $requester_login !== '') {
            $line = 'Journal #' . (int) $id . ' — Report contact: ' . $name .
                ' | Recorded requester login: ' . $requester_login;
        }
        return $line . ' | Reservation phone: ' . $phone;
    }

    private function requester_name_differs(array $contact): bool
    {
        $name = trim((string) ($contact['name'] ?? ''));
        $requester = trim((string) ($contact['requester_name'] ?? ''));
        if ($name === '' || $requester === '') {
            return false;
        }
        $name = preg_replace('/\s+/', ' ', $name);
        $requester = preg_replace('/\s+/', ' ', $requester);
        if (function_exists('mb_strtolower')) {
            return mb_strtolower($name, 'UTF-8') !== mb_strtolower($requester, 'UTF-8');
        }
        return strcasecmp($name, $requester) !== 0;
    }

    private function format_issue(array $issue): string
    {
        $line = $this->review_contact($issue['id']) . ': ' . $issue['message'];
        if ($issue['other_id'] !== null) {
            $line .= ' Other reservation: ' . $this->review_contact($issue['other_id']) . '.';
        }
        return $line;
    }

    private function form_entry($id): array
    {
        if (!$id || !class_exists('GFAPI')) {
            return [];
        }
        if (!array_key_exists($id, $this->entry_cache)) {
            $entry = GFAPI::get_entry($id);
            $this->entry_cache[$id] = is_array($entry) ? $entry : [];
        }
        return $this->entry_cache[$id];
    }

    private function clean_phone($value): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        $value = trim((string) $value);
        // Do not silently drop extensions, letters or other unexpected input.
        if (!preg_match('/^\+?[0-9 ().-]+$/D', $value)) {
            return '';
        }
        $digits = preg_replace('/\D/', '', $value);
        if (strlen($digits) === 11 && $digits[0] === '1') {
            $digits = substr($digits, 1);
        }
        return strlen($digits) === 10 ? $digits : '';
    }

    private function clean_name($value): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        $name = trim((string) $value);
        // Reject formula-like text and control characters, including newlines.
        if ($name === '' || preg_match('/^[=+@-]|[\x00-\x1f\x7f]/', $name)) {
            return '';
        }
        return $name;
    }

    private function reservation_name(array $journal, array $form): array
    {
        $requester = trim((string) ($journal['requester_id'] ?? ''));
        // The winter form writes "Display Name (user_login)" or user_login.
        $login = $requester;
        $display = '';
        if (preg_match('/^(.*?)\s*\(([^()]+)\)$/D', $requester, $m)) {
            $display = trim($m[1]);
            $login = trim($m[2]);
        }
        $request_user = $login !== '' ? get_user_by('login', $login) : false;

        // Preserve the journal's recorded display name before resolving
        // the preferred account contact. Even when the login resolves to
        // the same WordPress account, the historical requester name may
        // differ from its current profile name. For login-only journal
        // entries, include a resolved requester name if actually available.
        $requester_details = ['name' => $display, 'login' => $login];
        if ($requester_details['name'] === '' && $request_user) {
            $requester_first = $this->clean_name($request_user->first_name);
            $requester_last = $this->clean_name($request_user->last_name);
            if ($requester_first !== '' && $requester_last !== '') {
                $requester_details['name'] = $requester_first . ' ' . $requester_last;
            } else {
                $requester_display = trim((string) $request_user->display_name);
                if ($requester_display !== '' && strcasecmp($requester_display, $login) !== 0) {
                    $requester_details['name'] = $requester_display;
                }
            }
        }
        $author = !empty($form['created_by']) ? get_userdata((int) $form['created_by']) : false;
        if ($author && $request_user && (int) $author->ID !== (int) $request_user->ID) {
            $this->issue($journal['id'], 'Form author and journal requester differ; using original form author, verify reservationist.');
        }

        // Prefer the original Gravity Forms author over a later journal editor.
        $user = $author ?: $request_user;
        if ($user) {
            $first = $this->clean_name($user->first_name);
            $last = $this->clean_name($user->last_name);
            if ($first !== '' && $last !== '') {
                return [$first, $last, $requester_details];
            }
            $display = trim((string) $user->display_name);
        }
        // Only use an actual display name, not a username or the first guest.
        $parts = preg_split('/\s+/', $display, 2, PREG_SPLIT_NO_EMPTY);
        if (count($parts ?: []) === 2) {
            $this->issue($journal['id'], 'Name split from display name; verify first/last name.');
            return [$this->clean_name($parts[0]), $this->clean_name($parts[1]), $requester_details];
        }
        return ['', '', $requester_details];
    }

    private function complete(array $row): bool
    {
        foreach (self::HEADERS as $header) {
            if (!isset($row[$header]) || $row[$header] === '') {
                return false;
            }
        }
        return true;
    }

    public function render($start_date, $end_date): void
    {
        $rows = $this->get_data($start_date, $end_date);
        $ready = count(array_filter($rows, [$this, 'complete']));
        // Build the download from the exact rows already visible on this
        // authorized report page, not from a second WordPress admin request.
        $filename = 'parking_lot-' . str_replace('-', '', $start_date) .
                    '-' . str_replace('-', '', $end_date) . '.csv';
        $download_url = 'data:text/csv;charset=utf-8;base64,' .
                        base64_encode($this->build_csv($rows));
        $excel_filename = substr($filename, 0, -4) . '.xlsx';
        $excel_url = 'data:application/vnd.openxmlformats-officedocument.spreadsheetml.sheet;base64,' .
                     base64_encode($this->build_xlsx($rows));

        // This page needs normal document scrolling, not a nested box
        // squeezed beneath the surrounding WordPress admin notices.
        echo '<style>
            html.skibacs-parking-page {height:auto!important;max-height:none!important;overflow-y:auto!important;}
            html.skibacs-parking-page body,html.skibacs-parking-page #wpwrap,html.skibacs-parking-page #wpcontent,html.skibacs-parking-page #wpbody,html.skibacs-parking-page #wpbody-content {height:auto!important;max-height:none!important;overflow:visible!important;}
            #skibacs-parking-scroll {width:auto!important;max-width:none!important;height:auto!important;max-height:none!important;overflow:visible!important;box-sizing:border-box;}
            #skibacs-parking-scroll .skibacs-parking-heading {display:flex;align-items:center;justify-content:space-between;gap:12px;min-height:48px;}
            #skibacs-parking-scroll .skibacs-parking-heading h2 {margin:0;}
            #skibacs-parking-scroll table th {position:sticky;top:32px;background:#f6f7f7;z-index:1;}
            @media screen and (max-width:782px) {#skibacs-parking-scroll table th {top:46px;}}
            html.skibacs-parking-page.skibacs-parking-full {overflow:hidden!important;}
            #skibacs-parking-scroll.is-full-window {position:fixed!important;inset:0!important;z-index:1000000!important;margin:0!important;padding:16px 20px!important;background:#f0f0f1!important;width:auto!important;height:auto!important;max-height:none!important;overflow:auto!important;overscroll-behavior:contain;}
            #skibacs-parking-scroll.is-full-window .skibacs-parking-heading {position:sticky;top:0;z-index:3;background:#f0f0f1;}
            #skibacs-parking-scroll.is-full-window table th {top:48px;}
        </style>';
        echo '<div class="wrap" id="skibacs-parking-scroll" role="region" aria-label="Parking Lot Report" tabindex="0">' .
            '<div class="skibacs-parking-heading"><h2>Parking Lot Report</h2>' .
            '<button type="button" class="button" id="skibacs-parking-toggle" aria-pressed="false" hidden>Full window view</button></div>';
        echo '<p><strong>' . esc_html($start_date) . ' through ' . esc_html($end_date) .
            '</strong> &mdash; both check-in and checkout dates included.</p>';
        echo '<p>Active journal reservations: ' . (int) $this->matched_count .
            ' | Unique plates: ' . count($rows) . ' | Complete CSV rows: ' . $ready . '.</p>';
        echo '<p>Review exceptions and add any group vehicles collected outside the website before uploading to Crystal Mountain. Multiple cars use the reservation contact.</p>';

        if ($this->issues) {
            echo '<div class="notice notice-warning inline"><p><strong>Review before uploading (' .
                count($this->issues) . ' notices)</strong></p><ul style="list-style:disc;padding-left:2em">';
            foreach ($this->issues as $issue) {
                echo '<li>' . esc_html($this->format_issue($issue)) . '</li>';
            }
            echo '</ul></div>';
        }
        // This fixed data: scheme plus base64 CSV is safe for an escaped
        // attribute. The download attribute tells the browser to save it.
        echo '<p><a class="button button-primary" download="' . esc_attr($filename) .
            '" href="' . esc_attr($download_url) . '">Download CSV</a> ' .
            '<a class="button" download="' . esc_attr($excel_filename) .
            '" href="' . esc_attr($excel_url) . '">Download Excel (.xlsx)</a></p>';
        echo '<p>Scroll down to review every vehicle, or use Full window view. Excel preserves names, phone numbers and plates as text.</p>';
        if (!$rows) {
            echo '<p>No usable license plates found for this date range.</p>';
        } else {
            echo '<table class="widefat striped"><thead><tr>';
            foreach (self::HEADERS as $header) {
                echo '<th scope="col">' . esc_html($header) . '</th>';
            }
            echo '<th scope="col">Review</th></tr></thead><tbody>';
            foreach ($rows as $row) {
                echo '<tr>';
                foreach (self::HEADERS as $header) {
                    echo '<td>' . esc_html($row[$header]) . '</td>';
                }
                echo '<td>' . ($this->complete($row) ? '' : 'Incomplete &mdash; excluded from CSV') . '</td></tr>';
            }
            echo '</tbody></table>';
        }
        echo '</div>';
        // Remove any enclosing overflow constraints on this page only.
        // Full window mode moves the report outside the shared layout so
        // ancestor clipping cannot constrain its viewport. Closing restores
        // its original place and the document scroll position.
        echo '<script>(function(){
            var report=document.getElementById("skibacs-parking-scroll");
            var button=document.getElementById("skibacs-parking-toggle");
            if(!report||!button){return;}
            var root=document.documentElement;
            root.classList.add("skibacs-parking-page");
            var node=report.parentElement;
            while(node&&node!==root){
                node.style.setProperty("overflow","visible","important");
                node.style.setProperty("height","auto","important");
                node.style.setProperty("max-height","none","important");
                node=node.parentElement;
            }
            var marker=document.createComment("Parking Lot Report original location");
            var expanded=false;
            var previousScroll=0;
            button.hidden=false;
            function toggle(){
                if(!expanded){
                    previousScroll=window.scrollY;
                    report.parentNode.insertBefore(marker,report);
                    document.body.appendChild(report);
                    report.classList.add("is-full-window");
                    root.classList.add("skibacs-parking-full");
                    button.textContent="Exit full window";
                    button.setAttribute("aria-pressed","true");
                    expanded=true;
                    report.scrollTop=0;
                    button.focus({preventScroll:true});
                }else{
                    report.classList.remove("is-full-window");
                    root.classList.remove("skibacs-parking-full");
                    marker.parentNode.insertBefore(report,marker);
                    marker.parentNode.removeChild(marker);
                    button.textContent="Full window view";
                    button.setAttribute("aria-pressed","false");
                    expanded=false;
                    button.focus({preventScroll:true});
                    window.scrollTo(0,previousScroll);
                }
            }
            button.addEventListener("click",toggle);
            document.addEventListener("keydown",function(event){
                if(expanded&&event.key==="Escape"){event.preventDefault();toggle();}
                if(expanded&&event.key==="Tab"){
                    var items=report.querySelectorAll("a[href],button:not([disabled]),[tabindex]:not([tabindex=\"-1\"])");
                    if(items.length){
                        var first=items[0],last=items[items.length-1];
                        if(event.shiftKey&&document.activeElement===first){event.preventDefault();last.focus();}
                        else if(!event.shiftKey&&document.activeElement===last){event.preventDefault();first.focus();}
                    }
                }
            });
        })();</script>';
    }

    private function build_csv(array $rows): string
    {
        $output = fopen('php://temp', 'w+b');
        if ($output === false) {
            wp_die('Could not prepare CSV.');
        }

        fwrite($output, "\xEF\xBB\xBF");
        fputcsv($output, self::HEADERS, ',', '"', '');
        foreach ($rows as $row) {
            if (!$this->complete($row)) {
                continue;
            }
            $line = [];
            foreach (self::HEADERS as $header) {
                $line[] = $row[$header];
            }
            fputcsv($output, $line, ',', '"', '');
        }
        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);
        if ($csv === false) {
            wp_die('Could not prepare CSV.');
        }
        return $csv;
    }

    /**
     * Produce a real, minimal XLSX workbook containing exactly the CSV
     * columns and complete rows. Inline strings and the text cell format
     * prevent spreadsheet applications from interpreting identifiers as
     * currency, dates or numbers. No additional title/date row is emitted.
     */
    private function build_xlsx(array $rows): string
    {
        $all = [self::HEADERS];
        foreach ($rows as $row) {
            if (!$this->complete($row)) {
                continue;
            }
            $line = [];
            foreach (self::HEADERS as $header) {
                $line[] = $row[$header];
            }
            $all[] = $line;
        }

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $sheet = $xml . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' .
            '<dimension ref="A1:D' . count($all) . '"/>' .
            '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A2" sqref="A2"/></sheetView></sheetViews>' .
            '<sheetFormatPr defaultRowHeight="15"/>' .
            '<cols><col min="1" max="2" width="23" customWidth="1"/><col min="3" max="4" width="17" customWidth="1"/></cols><sheetData>';

        foreach ($all as $index => $line) {
            $number = $index + 1;
            $style = $index === 0 ? 1 : 0;
            $sheet .= '<row r="' . $number . '">';
            foreach ($line as $column => $value) {
                $ref = chr(65 + $column) . $number;
                $value = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $sheet .= '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">' . $value . '</t></is></c>';
            }
            $sheet .= '</row>';
        }
        $sheet .= '</sheetData></worksheet>';

        $parts = [
            '[Content_Types].xml' => $xml .
                '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' .
                '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' .
                '<Default Extension="xml" ContentType="application/xml"/>' .
                '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' .
                '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' .
                '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => $xml .
                '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' .
                '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => $xml .
                '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">' .
                '<bookViews><workbookView/></bookViews><sheets><sheet name="Parking Lot" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => $xml .
                '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' .
                '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>' .
                '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => $xml .
                '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' .
                '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>' .
                '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>' .
                '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>' .
                '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' .
                '<cellXfs count="2"><xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>' .
                '<xf numFmtId="49" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyNumberFormat="1"/></cellXfs>' .
                '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
            'xl/worksheets/sheet1.xml' => $sheet,
        ];
        return $this->zip_parts($parts);
    }

    /**
     * A small ZIP32 container, using the standard uncompressed (stored)
     * method. The six fixed XLSX entries are small, so no ZIP extension,
     * temporary file or additional WordPress plugin is needed.
     */
    private function zip_parts(array $parts): string
    {
        $local = '';
        $central = '';
        $date = 33; // Valid DOS date: 1980-01-01.
        foreach ($parts as $name => $contents) {
            $size = strlen($contents);
            $name_length = strlen($name);
            $offset = strlen($local);
            $crc = crc32($contents);
            $local .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, 0, $date,
                $crc, $size, $size, $name_length, 0) . $name . $contents;
            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, 0, $date,
                $crc, $size, $size, $name_length, 0, 0, 0, 0, 0, $offset) . $name;
        }
        $count = count($parts);
        return $local . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count,
            strlen($central), strlen($local), 0);
    }

    public function export_csv($start_date, $end_date): void
    {
        // Legacy export URLs show the report with its corrected download
        // button. Do not send an attachment from a rendered admin page.
        $this->render($start_date, $end_date);
    }
}
