<?php
/**
 * Sri Lanka Scout Association Members Information Form.
 * Eligible census list downloads as an .xlsx sheet. A paid copy of the same
 * sheet marks registered scouts and counts unregistered Recruit rows.
 */

function census_form_ensure_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    @$conn->query(
        "CREATE TABLE IF NOT EXISTS `census_recruit_payment` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `census_year` SMALLINT UNSIGNED NOT NULL,
          `wdb_group_id` INT UNSIGNED NULL,
          `group_name` VARCHAR(160) NOT NULL DEFAULT '',
          `headcount` INT UNSIGNED NOT NULL DEFAULT 0,
          `fee_amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `paid_date` DATE NOT NULL,
          `invoice_id` INT UNSIGNED NULL,
          `invoice_line_id` INT UNSIGNED NULL,
          `recorded_by` VARCHAR(80) NULL,
          `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_crp_year` (`census_year`),
          KEY `idx_crp_invoice` (`invoice_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    if (!table_exists($conn, 'finance_invoice_line')) {
        return;
    }
    $res = @$conn->query("SHOW COLUMNS FROM finance_invoice_line LIKE 'line_type'");
    if ($res && ($row = $res->fetch_assoc())) {
        $type = (string) ($row['Type'] ?? '');
        if (!str_contains($type, 'census_recruit')) {
            @$conn->query(
                "ALTER TABLE finance_invoice_line
                 MODIFY `line_type` ENUM('census_scout','census_leader','census_recruit','donation','other') NOT NULL"
            );
        }
    }
    if ($res) {
        $res->free();
    }
}

function census_form_can_upload(mysqli $conn): bool
{
    return function_exists('finance_can_collect') && finance_can_collect($conn);
}

function census_form_can_open(): bool
{
    if (function_exists('access_is_leader') && access_is_leader()) {
        return true;
    }
    if (function_exists('access_is_district') && access_is_district()) {
        return true;
    }
    return function_exists('access_is_portal_admin') && access_is_portal_admin();
}

/**
 * Groups this user may put on the form. Leaders are limited to their own groups.
 *
 * @return list<array<string,mixed>>
 */
function census_form_allowed_groups(?mysqli $conn_wdb): array
{
    $groups = ($conn_wdb instanceof mysqli && function_exists('fetch_wdb_groups'))
        ? fetch_wdb_groups($conn_wdb, true)
        : [];
    if (function_exists('access_sees_all_scouts') && access_sees_all_scouts()) {
        return $groups;
    }
    $access = function_exists('staff_access') ? staff_access() : [];
    $ids = array_map('intval', $access['group_ids'] ?? []);
    $names = array_map(static fn($n) => strtolower(trim((string) $n)), $access['group_names'] ?? []);
    $out = [];
    foreach ($groups as $g) {
        $gid = (int) ($g['id'] ?? 0);
        $name = strtolower(trim((string) ($g['name'] ?? '')));
        if ($ids && in_array($gid, $ids, true)) {
            $out[] = $g;
            continue;
        }
        if (!$ids && $names && in_array($name, $names, true)) {
            $out[] = $g;
        }
    }
    return $out;
}

/**
 * Active scouts in the group who have not yet paid this census year.
 *
 * @return list<array<string,mixed>>
 */
function census_form_eligible_scouts(mysqli $conn, int $year, int $groupId, string $groupName): array
{
    $year = (int) $year;
    $scope = function_exists('access_scout_scope_sql') ? access_scout_scope_sql('s', false) : '1=1';
    $where = [
        $scope,
        "COALESCE(s.membership_status,'active')='active'",
        's.sc_status=1',
        'p.id IS NULL',
    ];
    $types = '';
    $bind = [];
    if ($groupId > 0 && column_exists($conn, 'scout', 'wdb_group_id')) {
        $where[] = 's.wdb_group_id = ?';
        $types .= 'i';
        $bind[] = $groupId;
    } elseif ($groupName !== '') {
        $where[] = 's.sc_Group = ?';
        $types .= 's';
        $bind[] = $groupName;
    } else {
        return [];
    }
    $sql = 'SELECT s.sc_Id, s.sc_RegNo, s.sc_firstName, s.sc_lastName, s.sc_DOB, s.sc_Gender, s.sc_highestAwd, s.sc_Section, s.sc_Group'
        . (column_exists($conn, 'scout', 'wdb_group_id') ? ', s.wdb_group_id' : '')
        . ' FROM scout s
        LEFT JOIN scout_census_payment p ON p.sc_Id = s.sc_Id AND p.census_year = ' . $year . '
        WHERE ' . implode(' AND ', $where);
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return [];
    }
    if ($types !== '') {
        $stmt->bind_param($types, ...$bind);
    }
    if (!$stmt->execute()) {
        $stmt->close();
        return [];
    }
    $rows = [];
    $res = $stmt->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    $stmt->close();
    usort($rows, static function (array $a, array $b): int {
        $ra = census_form_section_rank((string) ($a['sc_Section'] ?? ''));
        $rb = census_form_section_rank((string) ($b['sc_Section'] ?? ''));
        if ($ra !== $rb) {
            return $ra <=> $rb;
        }
        $na = strtolower(trim((string) ($a['sc_firstName'] ?? '') . ' ' . (string) ($a['sc_lastName'] ?? '')));
        $nb = strtolower(trim((string) ($b['sc_firstName'] ?? '') . ' ' . (string) ($b['sc_lastName'] ?? '')));
        return $na <=> $nb;
    });
    return $rows;
}

function census_form_section_rank(string $section): int
{
    $key = strtolower($section);
    if (str_contains($key, 'supipi') || str_contains($key, 'pre-cub') || str_contains($key, 'pre cub')) {
        return 1;
    }
    if (str_contains($key, 'singithi')) {
        return 2;
    }
    if (str_contains($key, 'cub')) {
        return 3;
    }
    if (str_contains($key, 'junior')) {
        return 4;
    }
    if (str_contains($key, 'senior')) {
        return 6;
    }
    if (str_contains($key, 'rover')) {
        return 7;
    }
    if (str_contains($key, 'scout')) {
        return 5;
    }
    return 8;
}

function census_form_reg_is_blank(string $reg): bool
{
    $reg = trim($reg);
    return $reg === '' || $reg === '-' || $reg === '—' || $reg === '–' || $reg === '−';
}

function census_form_is_recruit_award(string $award): bool
{
    return strcasecmp(trim($award), 'Recruit') === 0;
}

/**
 * @param array<string,mixed> $group fetch_wdb_group shape or a groups-list row
 * @param list<array<string,mixed>> $scouts
 */
function census_form_build_xlsx(int $year, array $group, array $scouts): string
{
    if (!class_exists('ZipArchive')) {
        return '';
    }
    $groupName = trim((string) ($group['name'] ?? ''));
    $nhq = trim((string) ($group['registration_number'] ?? $group['reg'] ?? ''));
    $districtNo = function_exists('group_number_from_name') ? group_number_from_name($groupName) : '';
    $slots = max(25, count($scouts) + 8);
    $firstData = 9;
    $lastData = $firstData + $slots - 1;
    $signRow = $lastData + 2;
    $labelRow = $signRow + 1;
    $subRow = $labelRow + 1;

    $rowsXml = '';
    $rowsXml .= census_xlsx_row(1, 24, [
        ['A', "SRI LANKA SCOUT ASSOCIATION\nශ්‍රී ලංකා බාලදක්ෂ සංගමය", 1],
    ]);
    $rowsXml .= census_xlsx_row(2, 22, [
        ['A', 'MEMBERS INFORMATION FORM - ' . $year . "\nසාමාජික තොරතුරු පත්‍රය - " . $year, 2],
    ]);
    $rowsXml .= census_xlsx_row(3, 18, [
        ['A', 'District / දිස්ත්‍රික්කය : Kalutara', 3],
    ]);
    $rowsXml .= census_xlsx_row(4, 18, [
        ['A', 'Name of Scout Group / බාලදක්ෂ කණ්ඩායම : ' . $groupName, 3],
    ]);
    $rowsXml .= census_xlsx_row(5, 18, [
        ['A', 'NHQ Regd. No. : ' . $nhq, 3],
        ['E', 'District Regd No. : ' . $districtNo, 3],
    ]);
    $rowsXml .= census_xlsx_row(7, 36, [
        ['A', 'Serial No', 4],
        ['B', 'Name of Supipi Scout/Singithi Scout/Cub Scout/Scout/Rover', 4],
        ['E', 'Date of Birth', 4],
        ['F', 'Dis. Regd.No.', 4],
        ['G', 'Highest Award Gained', 4],
    ]);
    $rowsXml .= census_xlsx_row(8, 18, [
        ['C', 'M', 4],
        ['D', 'F', 4],
    ]);

    for ($i = 0; $i < $slots; $i++) {
        $scout = $scouts[$i] ?? null;
        $serial = str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT);
        $name = '';
        $dob = '';
        $reg = '';
        $award = '';
        $male = '';
        $female = '';
        if (is_array($scout)) {
            $name = trim((string) ($scout['sc_firstName'] ?? '') . ' ' . (string) ($scout['sc_lastName'] ?? ''));
            $dob = census_form_format_dob((string) ($scout['sc_DOB'] ?? ''));
            $reg = trim((string) ($scout['sc_RegNo'] ?? ''));
            $award = trim((string) ($scout['sc_highestAwd'] ?? ''));
            $gender = strtolower(trim((string) ($scout['sc_Gender'] ?? '')));
            if ($gender !== '' && (str_starts_with($gender, 'f') || str_contains($gender, 'female'))) {
                $female = '✓';
            } elseif ($gender !== '' && (str_starts_with($gender, 'm') || str_contains($gender, 'male'))) {
                $male = '✓';
            }
        }
        $rowsXml .= census_xlsx_row($firstData + $i, 18, [
            ['A', $serial, 6],
            ['B', $name, 5],
            ['C', $male, 6],
            ['D', $female, 6],
            ['E', $dob, 6],
            ['F', $reg, 5],
            ['G', $award, 5],
        ]);
    }

    $rowsXml .= census_xlsx_row($signRow, 18, [
        ['A', '................................', 3],
        ['E', '................................', 3],
    ]);
    $rowsXml .= census_xlsx_row($labelRow, 18, [
        ['A', 'සමූහ බාලදක්ෂ නායක', 3],
        ['E', 'දිස්ත්‍රික් කොමසාරිස්', 3],
    ]);
    $rowsXml .= census_xlsx_row($subRow, 18, [
        ['A', 'Group Scout Leader', 3],
        ['E', 'District Commissioner', 3],
    ]);

    $merges = [
        'A1:G1', 'A2:G2', 'A3:G3', 'A4:G4', 'A5:C5', 'E5:G5',
        'A7:A8', 'B7:D7', 'E7:E8', 'F7:F8', 'G7:G8',
        'A' . $signRow . ':C' . $signRow, 'E' . $signRow . ':G' . $signRow,
        'A' . $labelRow . ':C' . $labelRow, 'E' . $labelRow . ':G' . $labelRow,
        'A' . $subRow . ':C' . $subRow, 'E' . $subRow . ':G' . $subRow,
    ];
    $mergeXml = '';
    foreach ($merges as $ref) {
        $mergeXml .= '<mergeCell ref="' . $ref . '"/>';
    }

    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
        . '<dimension ref="A1:G' . $subRow . '"/>'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="8" topLeftCell="A9" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="18"/>'
        . '<cols>'
        . '<col min="1" max="1" width="12" customWidth="1"/>'
        . '<col min="2" max="2" width="46" customWidth="1"/>'
        . '<col min="3" max="3" width="5" customWidth="1"/>'
        . '<col min="4" max="4" width="5" customWidth="1"/>'
        . '<col min="5" max="5" width="16" customWidth="1"/>'
        . '<col min="6" max="6" width="26" customWidth="1"/>'
        . '<col min="7" max="7" width="24" customWidth="1"/>'
        . '</cols>'
        . '<sheetData>' . $rowsXml . '</sheetData>'
        . '<mergeCells count="' . count($merges) . '">' . $mergeXml . '</mergeCells>'
        . '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.2" footer="0.2"/>'
        . '<pageSetup paperSize="9" orientation="portrait" fitToWidth="1" fitToHeight="0"/>'
        . '</worksheet>';

    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="4">'
        . '<font><sz val="11"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="16"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="13"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="10"/><name val="Calibri"/></font>'
        . '</fonts>'
        . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
        . '<borders count="2">'
        . '<border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border><left style="thin"/><right style="thin"/><top style="thin"/><bottom style="thin"/><diagonal/></border>'
        . '</borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="7">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="3" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
        . '</cellXfs>'
        . '</styleSheet>';

    $tmp = tempnam(sys_get_temp_dir(), 'ksxf');
    if ($tmp === false) {
        return '';
    }
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
        @unlink($tmp);
        return '';
    }
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '</Types>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>');
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets><sheet name="Members" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '</Relationships>');
    $zip->addFromString('xl/styles.xml', $styles);
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
    $zip->close();
    $bin = (string) file_get_contents($tmp);
    @unlink($tmp);
    return $bin;
}

function census_form_format_dob(string $dob): string
{
    $dob = trim($dob);
    if ($dob === '' || str_starts_with($dob, '0000')) {
        return '';
    }
    $ts = strtotime($dob);
    if ($ts === false) {
        return '';
    }
    return date('d/m/Y', $ts);
}

/**
 * @param list<array{0:string,1:string,2:int}> $cells [col, text, style]
 */
function census_xlsx_row(int $row, int $height, array $cells): string
{
    $xml = '<row r="' . $row . '" ht="' . $height . '" customHeight="1">';
    foreach ($cells as $cell) {
        $ref = $cell[0] . $row;
        $text = census_xlsx_text((string) $cell[1]);
        $style = (int) $cell[2];
        $space = str_contains((string) $cell[1], "\n") ? ' xml:space="preserve"' : '';
        $xml .= '<c r="' . $ref . '" t="inlineStr" s="' . $style . '"><is><t' . $space . '>' . $text . '</t></is></c>';
    }
    return $xml . '</row>';
}

function census_xlsx_text(string $value): string
{
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? $value;
    return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

/**
 * @return array{ok:bool,error?:string,rows?:list<array{row:int,name:string,reg:string,award:string}>}
 */
function census_form_parse_xlsx(string $path): array
{
    if (!class_exists('ZipArchive')) {
        return ['ok' => false, 'error' => 'Excel support is not available on this server (ZipArchive).'];
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        return ['ok' => false, 'error' => 'Could not open that Excel file. Download the Members Information Form and upload the same .xlsx file.'];
    }
    $shared = [];
    $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
    if (is_string($sharedXml) && $sharedXml !== '') {
        $shared = census_xlsx_shared_strings($sharedXml);
    }
    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    if (!is_string($sheetXml) || $sheetXml === '') {
        $sheetXml = census_xlsx_first_sheet($zip);
    }
    $zip->close();
    if (!is_string($sheetXml) || $sheetXml === '') {
        return ['ok' => false, 'error' => 'The workbook has no worksheet.'];
    }
    $grid = census_xlsx_grid($sheetXml, $shared);
    $headerRow = 0;
    $cols = ['name' => '', 'reg' => '', 'award' => ''];
    foreach ($grid as $r => $cells) {
        $joined = strtolower(implode(' ', $cells));
        if (str_contains($joined, 'highest') && str_contains($joined, 'award')) {
            $headerRow = (int) $r;
            foreach ($cells as $col => $text) {
                $t = strtolower(trim($text));
                if (str_contains($t, 'name')) {
                    $cols['name'] = (string) $col;
                } elseif (str_contains($t, 'regd') || str_contains($t, 'reg. no') || str_contains($t, 'reg no')) {
                    $cols['reg'] = (string) $col;
                } elseif (str_contains($t, 'award') || str_contains($t, 'highest')) {
                    $cols['award'] = (string) $col;
                }
            }
            break;
        }
    }
    if ($headerRow === 0 || $cols['name'] === '' || $cols['reg'] === '' || $cols['award'] === '') {
        return ['ok' => false, 'error' => 'This sheet is not the Members Information Form. Use the downloaded Excel file.'];
    }
    $dataStart = $headerRow + 1;
    $next = $grid[$headerRow + 1] ?? [];
    $nextVals = array_map(static fn($v) => strtoupper(trim((string) $v)), $next);
    if (in_array('M', $nextVals, true) && in_array('F', $nextVals, true)) {
        $dataStart = $headerRow + 2;
    }
    $rows = [];
    ksort($grid);
    foreach ($grid as $r => $cells) {
        if ((int) $r < $dataStart) {
            continue;
        }
        $name = trim((string) ($cells[$cols['name']] ?? ''));
        $reg = trim((string) ($cells[$cols['reg']] ?? ''));
        $award = trim((string) ($cells[$cols['award']] ?? ''));
        if (census_form_is_footer($name) || census_form_is_footer($award)) {
            break;
        }
        if ($name === '' && census_form_reg_is_blank($reg) && $award === '') {
            continue;
        }
        $rows[] = ['row' => (int) $r, 'name' => $name, 'reg' => $reg, 'award' => $award];
    }
    return ['ok' => true, 'rows' => $rows];
}

function census_form_is_footer(string $text): bool
{
    $t = strtolower($text);
    return str_contains($t, 'group scout leader')
        || str_contains($t, 'district commissioner')
        || str_contains($text, 'නායක')
        || str_contains($text, 'කොමසාරිස්');
}

/** @return list<string> */
function census_xlsx_shared_strings(string $xml): array
{
    $dom = new DOMDocument();
    if (!@$dom->loadXML($xml)) {
        return [];
    }
    $out = [];
    foreach ($dom->getElementsByTagName('si') as $si) {
        $text = '';
        foreach ($si->getElementsByTagName('t') as $t) {
            $text .= $t->textContent;
        }
        $out[] = $text;
    }
    return $out;
}

function census_xlsx_first_sheet(ZipArchive $zip): string
{
    $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
    if (!is_string($rels) || !preg_match('/Target="([^"]*worksheets\/[^"]+\.xml)"/', $rels, $m)) {
        return '';
    }
    $target = 'xl/' . ltrim(str_replace('\\', '/', $m[1]), '/');
    $xml = $zip->getFromName($target);
    return is_string($xml) ? $xml : '';
}

/**
 * @param list<string> $shared
 * @return array<int,array<string,string>>
 */
function census_xlsx_grid(string $xml, array $shared): array
{
    $dom = new DOMDocument();
    if (!@$dom->loadXML($xml)) {
        return [];
    }
    $grid = [];
    foreach ($dom->getElementsByTagName('c') as $cell) {
        $ref = (string) $cell->getAttribute('r');
        if (!preg_match('/^([A-Z]+)(\d+)$/', $ref, $m)) {
            continue;
        }
        $col = $m[1];
        $row = (int) $m[2];
        $type = (string) $cell->getAttribute('t');
        $value = '';
        if ($type === 'inlineStr') {
            foreach ($cell->getElementsByTagName('t') as $t) {
                $value .= $t->textContent;
            }
        } elseif ($type === 's') {
            $v = $cell->getElementsByTagName('v')->item(0);
            $idx = $v ? (int) $v->textContent : -1;
            $value = $shared[$idx] ?? '';
        } else {
            $v = $cell->getElementsByTagName('v')->item(0);
            $value = $v ? (string) $v->textContent : '';
        }
        $grid[$row][$col] = $value;
    }
    return $grid;
}

/**
 * Turn parsed form rows into invoice lines.
 * Recruit + blank Dis. Regd. No. is a headcount only. Any other row is a registered scout.
 *
 * @param list<array{row:int,name:string,reg:string,award:string}> $parsed
 * @return array{lines:list<array<string,mixed>>,results:list<array<string,mixed>>,recruit_count:int}
 */
function census_form_build_paid_lines(mysqli $conn, array $parsed, int $year, string $paidDate, int $groupId, string $groupName): array
{
    $lines = [];
    $results = [];
    $recruitCount = 0;
    $seen = [];
    $fee = census_fee_for_year($conn, $year, 'scout');
    if ($fee === null) {
        return [
            'lines' => [],
            'results' => [['row' => '', 'reg' => '', 'ok' => false, 'msg' => 'No scout census fee is set for ' . $year . '.']],
            'recruit_count' => 0,
        ];
    }
    foreach ($parsed as $item) {
        $rowNo = (int) ($item['row'] ?? 0);
        $name = trim((string) ($item['name'] ?? ''));
        $reg = trim((string) ($item['reg'] ?? ''));
        $award = trim((string) ($item['award'] ?? ''));
        if (census_form_is_recruit_award($award) && census_form_reg_is_blank($reg)) {
            if (mb_strlen($name) < 2) {
                $results[] = ['row' => $rowNo, 'reg' => '', 'ok' => false, 'msg' => 'Recruit row needs a name.'];
                continue;
            }
            $recruitCount++;
            $results[] = ['row' => $rowNo, 'reg' => 'Recruit', 'ok' => true, 'msg' => $name . ' · recruit (not on the register)'];
            continue;
        }
        if (census_form_reg_is_blank($reg)) {
            $results[] = ['row' => $rowNo, 'reg' => '', 'ok' => false, 'msg' => ($name !== '' ? $name . ' · ' : '') . 'Dis. Regd. No. is required unless Highest Award is Recruit.'];
            continue;
        }
        $key = strtoupper($reg);
        if (isset($seen[$key])) {
            $results[] = ['row' => $rowNo, 'reg' => $reg, 'ok' => false, 'msg' => 'Duplicate in the file.'];
            continue;
        }
        $seen[$key] = true;
        $scout = census_resolve_scout($conn, $reg);
        if (!$scout) {
            $results[] = ['row' => $rowNo, 'reg' => $reg, 'ok' => false, 'msg' => ($name !== '' ? $name . ' · ' : '') . 'No registered scout with this Dis. Regd. No.'];
            continue;
        }
        if ((int) ($scout['sc_status'] ?? 1) === 0) {
            $results[] = ['row' => $rowNo, 'reg' => (string) $scout['sc_RegNo'], 'ok' => false, 'msg' => 'Inactive scout.'];
            continue;
        }
        if (census_is_scout_paid($conn, (int) $scout['sc_Id'], $year)) {
            $results[] = ['row' => $rowNo, 'reg' => (string) $scout['sc_RegNo'], 'ok' => false, 'msg' => 'Already paid for ' . $year . '.'];
            continue;
        }
        $lines[] = [
            'line_type' => 'census_scout',
            'description' => 'Scout census ' . $year . ' · ' . $scout['sc_RegNo'],
            'unit_amount' => (float) $fee,
            'qty' => 1,
            'census_year' => $year,
            'paid_date' => $paidDate,
            'sc_Id' => (int) $scout['sc_Id'],
            'scout_reg' => (string) $scout['sc_RegNo'],
        ];
        $label = trim((string) ($scout['sc_firstName'] ?? '') . ' ' . (string) ($scout['sc_lastName'] ?? ''));
        $results[] = ['row' => $rowNo, 'reg' => (string) $scout['sc_RegNo'], 'ok' => true, 'msg' => $label . ' · census paid'];
    }
    if ($recruitCount > 0) {
        $lines[] = [
            'line_type' => 'census_recruit',
            'description' => 'Recruit census ' . $year . ' · ' . $recruitCount . ' recruit' . ($recruitCount === 1 ? '' : 's') . ($groupName !== '' ? ' · ' . $groupName : ''),
            'unit_amount' => (float) $fee,
            'qty' => $recruitCount,
            'census_year' => $year,
            'paid_date' => $paidDate,
            'group_id' => $groupId,
            'group_name' => $groupName,
            'headcount' => $recruitCount,
        ];
    }
    return ['lines' => $lines, 'results' => $results, 'recruit_count' => $recruitCount];
}

function census_mark_recruit_paid_row(
    mysqli $conn,
    int $year,
    int $groupId,
    string $groupName,
    int $headcount,
    string $paidDate,
    float $feeAmount,
    int $invoiceId,
    int $lineId,
    string $by
): bool {
    census_form_ensure_schema($conn);
    $stmt = $conn->prepare(
        'INSERT INTO census_recruit_payment
        (census_year, wdb_group_id, group_name, headcount, fee_amount, paid_date, invoice_id, invoice_line_id, recorded_by)
        VALUES (?,?,?,?,?,?,?,?,?)'
    );
    if (!$stmt) {
        return false;
    }
    $gid = $groupId > 0 ? $groupId : null;
    $stmt->bind_param('iisidsiis', $year, $gid, $groupName, $headcount, $feeAmount, $paidDate, $invoiceId, $lineId, $by);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}
