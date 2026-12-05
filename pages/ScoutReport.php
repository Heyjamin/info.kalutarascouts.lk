<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_scout_viewer();

$reg = request_string('reg', 80, 'GET');
if ($reg === '') {
    $reg = request_string('reg', 80);
}
$scout = null;
$awards = [];
$profs = [];
$error = '';

$flash = flash_pull();
// Awards and proficiencies: Badge Secretary / district writers only. Attendance: leaders (own scouts) and district writers.
$canAssign = access_can_edit_progress();
$canMark = access_can_mark_attendance();
$eventsList = [];

if ($canMark && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_scout_event'])) {
    $guardError = null;
    if (!form_guard('scout-event', $guardError)) {
        flash_set('danger', $guardError ?? 'Security check failed.');
    } elseif (!access_reg_in_scope($conn, request_string('sc_RegNo', 80))) {
        flash_set('danger', 'You can only mark attendance for scouts of your own group and section.');
    } else {
        $postReg = request_string('sc_RegNo', 80);
        $eventId = request_int('event_id', 0);
        $status = request_enum('status', ['registered', 'attended', 'absent', 'excused'], 'attended');
        $nightsRaw = request_string('nights_camped', 10);
        $nights = $nightsRaw === '' ? null : request_int('nights_camped', 0);
        $ev = get_event($conn, $eventId);
        $result = upsert_event_attendance($conn, $eventId, $postReg, $status, $nights, current_username());
        if ($result['ok']) {
            log_scout_activity($conn, $postReg, 'event.attendance', 'Added to event: ' . ($ev['title'] ?? ('#' . $eventId)), [
                'event_id' => $eventId,
                'status' => $status,
            ]);
            flash_set('success', 'Event added to scout profile.');
        } else {
            flash_set('danger', $result['error'] ?? 'Could not add event.');
        }
    }
    header('Location: ScoutReport.php?reg=' . rawurlencode(request_string('sc_RegNo', 80)));
    exit();
}

if ($reg !== '') {
    $stmt = $conn->prepare('SELECT * FROM scout WHERE sc_RegNo = ? LIMIT 1');
    $stmt->bind_param('s', $reg);
    $stmt->execute();
    $scout = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($scout && !access_reg_in_scope($conn, $reg)) {
        $scout = null; // outside this person's group/section: behave as if it does not exist
    }
    if (!$scout) {
        $error = 'No scout found for that registration number.';
    } else {
        $awards = fetch_scout_award_records($conn, $reg);
        $profs = fetch_scout_proficiency_records($conn, $reg);
        $guardians = fetch_scout_guardians($conn, $reg);
        $scoutEvents = fetch_scout_events($conn, $reg);
        $totalNights = scout_total_camping_nights($conn, $reg);
        $scoutPhotoPath = fetch_scout_photo_path($conn, $reg);
        $groupId = (int) ($scout['wdb_group_id'] ?? 0);
        $wdbGroup = $groupId > 0 ? fetch_wdb_group($conn_wdb, $groupId) : null;
        if ($canMark) {
            $eventsList = fetch_events($conn, 300);
        }
    }
}
$guardians = $guardians ?? [];
$scoutEvents = $scoutEvents ?? [];
$totalNights = $totalNights ?? 0;
$scoutPhotoPath = $scoutPhotoPath ?? '';
$wdbGroup = $wdbGroup ?? null;
$joinedEventIds = [];
foreach ($scoutEvents as $se) {
    $joinedEventIds[(int) ($se['event_id'] ?? 0)] = true;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Scout Report</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head no-print">
        <div>
            <h2>Scout profile</h2>
            <p class="lede">Membership record, events, awards, and proficiency badges.</p>
        </div>
        <div class="ks-auth-actions">
            <?php if ($scout && $canAssign): ?>
                <a class="btn btn-primary" href="AssignAward.php?reg=<?php echo urlencode($scout['sc_RegNo']); ?>">Assign award</a>
                <a class="btn btn-secondary" href="AssignProficiency.php?reg=<?php echo urlencode($scout['sc_RegNo']); ?>">Assign badge</a>
            <?php endif; ?>
            <?php if ($scout && $canMark): ?>
                <a class="btn btn-secondary" href="Events.php">Events</a>
            <?php endif; ?>
            <?php if ($scout): ?><button class="btn btn-secondary" onclick="window.print()">Print report</button><?php endif; ?>
        </div>
    </div>
    <?php render_flash($flash); ?>
    <form method="get" class="ks-sheet no-print row g-2 align-items-end">
        <div class="col-md-6">
            <label class="form-label" for="reg">Registration number</label>
            <input class="form-control" id="reg" name="reg" value="<?php echo h($reg); ?>" placeholder="KL/…/SC/…">
        </div>
        <div class="col-md-3"><button class="btn btn-primary" type="submit">Open report</button></div>
    </form>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>
    <?php if ($scout): ?>
        <?php if ($canMark): ?>
            <form method="post" class="ks-sheet no-print" data-scout-event-form>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="add_scout_event" value="1">
                <input type="hidden" name="sc_RegNo" value="<?php echo h($scout['sc_RegNo']); ?>">
                <h3 style="margin-top:0;">Add event to this scout</h3>
                <p class="hint">Marks participation so it appears on this profile. Prefer “Attended” for completed camps.</p>
                <div class="row g-3 align-items-end">
                    <div class="col-md-5">
                        <label class="form-label">Event *</label>
                        <select class="form-select" name="event_id" required data-ks-select>
                            <option value="">Select event</option>
                            <?php foreach ($eventsList as $ev): ?>
                                <?php if (isset($joinedEventIds[(int) $ev['id']])) {
                                    continue;
                                } ?>
                                <option value="<?php echo (int) $ev['id']; ?>">
                                    <?php echo h(upper_text($ev['title'] ?? '') . ' · ' . fmt_date($ev['starts_on'] ?? '')); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Status</label>
                        <select class="form-select" name="status">
                            <option value="attended" selected>Attended</option>
                            <option value="registered">Registered</option>
                            <option value="absent">Absent</option>
                            <option value="excused">Excused</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Camping nights</label>
                        <input type="number" class="form-control" name="nights_camped" min="0" max="60" value="">
                    </div>
                    <div class="col-md-3">
                        <button class="btn btn-success" type="submit">Add to profile</button>
                    </div>
                    <div class="col-12 form-security" id="scoutEventHumanCheck"><?php echo turnstile_widget('scout-event'); ?></div>
                </div>
            </form>
        <?php endif; ?>

        <article class="scout-report" id="scout-profile-report">
            <?php
            render_scout_report_brand_header([
                'issued' => date('d M Y'),
                'doc_title' => 'Scout Profile Report',
                'doc_code' => (string) ($scout['sc_RegNo'] ?? ''),
            ]);
            render_scout_group_brand_strip($wdbGroup);
            ?>

            <section class="report-section report-identity">
                <div class="report-identity-top">
                    <div class="report-portrait">
                        <?php echo portrait_img_html($scoutPhotoPath, upper_text(($scout['sc_firstName'] ?? '') . ' ' . ($scout['sc_lastName'] ?? '')), 'portrait-bust'); ?>
                    </div>
                    <div class="report-identity-main">
                        <h1><?php echo h_upper(($scout['sc_firstName'] ?? '') . ' ' . ($scout['sc_lastName'] ?? '')); ?></h1>
                        <p class="report-identity-line">
                            <span class="report-pill"><?php echo h($scout['sc_RegNo']); ?></span>
                            <?php if (!empty($scout['sc_Section'])): ?><span class="report-pill"><?php echo h($scout['sc_Section']); ?></span><?php endif; ?>
                            <?php if (!empty($scout['sc_Group'])): ?><span class="report-pill"><?php echo h($scout['sc_Group']); ?></span><?php endif; ?>
                        </p>
                        <?php if (!empty($scout['OLD_Reg_No'])): ?>
                            <p class="report-identity-line hint mb-0">Previous register number: <?php echo h($scout['OLD_Reg_No']); ?></p>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="report-meta">
                    <?php
                    $metaBits = [
                        'Date of birth' => fmt_date($scout['sc_DOB'] ?? ''),
                        'Gender' => (string) ($scout['sc_Gender'] ?? ''),
                        'Joined' => fmt_date($scout['sc_JoinDate'] ?? ''),
                        'Phone' => (string) ($scout['sc_Telephone'] ?? ''),
                        'Email' => (string) ($scout['sc_Email'] ?? ''),
                        'Highest award' => upper_text($scout['sc_highestAwd'] ?? ''),
                        'Camping nights' => (string) (int) $totalNights,
                    ];
                    if (!empty($scout['membership_status'])) {
                        $metaBits['Membership'] = str_replace('_', ' ', (string) $scout['membership_status']);
                    }
                    if (!empty($scout['membership_year'])) {
                        $metaBits['Membership year'] = (string) (int) $scout['membership_year'];
                    }
                    if (function_exists('census_current_year') && function_exists('census_is_scout_paid')) {
                        $cy = census_current_year($conn);
                        $metaBits['Census ' . $cy] = census_is_scout_paid($conn, (int) $scout['sc_Id'], $cy) ? 'Paid' : 'Not paid';
                    }
                    foreach ($metaBits as $label => $value):
                        $show = trim((string) $value) !== '' ? (string) $value : '—';
                        $fit = in_array($label, ['Email', 'Highest award'], true) ? ' report-meta-fit' : '';
                    ?>
                        <div class="<?php echo trim($fit); ?>"><span><?php echo h($label); ?></span><strong><?php echo h($show); ?></strong></div>
                    <?php endforeach; ?>
                </div>
                <?php if (!empty($scout['sc_Address'])): ?>
                    <div class="report-address">
                        <span>Address</span>
                        <p><?php echo nl2br(h_upper($scout['sc_Address'])); ?></p>
                    </div>
                <?php endif; ?>
            </section>

            <section class="report-section">
                <div class="report-section-head"><h3 class="report-h">Guardians</h3></div>
                <?php if (!$guardians): ?>
                    <p class="report-empty">No guardian records for this scout.</p>
                <?php else: ?>
                    <div class="report-table-wrap">
                        <table class="table table-sm report-table">
                            <thead><tr><th>Name</th><th>Relation</th><th>Phone</th><th>Email</th><th>Role</th></tr></thead>
                            <tbody>
                            <?php foreach ($guardians as $g): ?>
                                <tr>
                                    <td><?php echo h_upper($g['full_name']); ?></td>
                                    <td><?php echo h($g['relation'] ?? ''); ?></td>
                                    <td><?php echo h($g['phone'] ?? ''); ?></td>
                                    <td><?php echo h($g['email'] ?? ''); ?></td>
                                    <td><?php echo !empty($g['is_primary']) ? 'Primary' : (!empty($g['is_emergency']) ? 'Emergency' : '—'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <?php
            $editLink = $canAssign
                ? static fn (array $row, string $kind): string => 'EditProgress.php?type=' . $kind . '&id=' . (int) ($row['rid'] ?? 0)
                : null;
            render_programme_section('Awards', $awards, (string) ($scout['sc_DOB'] ?? ''), 'No awards recorded.', '', $editLink, 'award');
            render_programme_section('Proficiency badges', $profs, (string) ($scout['sc_DOB'] ?? ''), 'No proficiency badges recorded.', '', $editLink, 'proficiency');
            render_scout_events_section($scoutEvents, (int) $totalNights, true);
            ?>

            <?php render_scout_report_brand_footer('Confidential youth membership record · For authorised Scout use only'); ?>
        </article>
    <?php endif; ?>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<script>
(function () {
  function fitReportMetaText() {
    document.querySelectorAll('.report-meta-fit strong').forEach(function (el) {
      el.style.fontSize = '';
      var style = window.getComputedStyle(el);
      var max = parseFloat(style.fontSize) || 14;
      var min = 7;
      var size = max;
      el.style.whiteSpace = 'nowrap';
      while (size > min && el.scrollWidth > el.clientWidth + 1) {
        size -= 0.4;
        el.style.fontSize = size + 'px';
      }
    });
  }
  fitReportMetaText();
  window.addEventListener('resize', fitReportMetaText);
  window.addEventListener('beforeprint', fitReportMetaText);
  if (window.matchMedia) {
    try {
      window.matchMedia('print').addListener(fitReportMetaText);
    } catch (e) {}
  }

  var form = document.querySelector('[data-scout-event-form]');
  if (!form) return;
  form.addEventListener('submit', function (e) {
    var host = document.getElementById('scoutEventHumanCheck');
    var widget = host ? host.querySelector('.cf-turnstile') : null;
    var token = host ? host.querySelector('[name="cf-turnstile-response"]') : null;
    if (widget) {
      if (!token || !token.value) {
        e.preventDefault();
        alert('Complete the human verification check before continuing.');
        return false;
      }
      var existing = form.querySelector('input[name="cf-turnstile-response"]');
      if (!existing) {
        existing = document.createElement('input');
        existing.type = 'hidden';
        existing.name = 'cf-turnstile-response';
        form.appendChild(existing);
      }
      existing.value = token.value;
    }
    return true;
  });
})();
</script>
</body>
</html>
<?php
$conn->close();
$conn_wdb->close();
