<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_attendance_marker();
ensure_events_schema($conn);
$canManageEvents = access_can_manage_events();

$eventId = request_int('id', 0, 'GET');
if ($eventId <= 0) {
    $eventId = request_int('event_id', 0);
}
$event = get_event($conn, $eventId);
if (!$event) {
    flash_set('danger', 'Event not found.');
    header('Location: Events.php');
    exit();
}

$flash = flash_pull();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    if (!form_guard('event-attendance', $guardError)) {
        flash_set('danger', $guardError ?? 'Security check failed.');
    } elseif (isset($_POST['remove_reg']) && !access_reg_in_scope($conn, request_string('remove_reg', 80))) {
        flash_set('danger', 'You can only change attendance for scouts of your own group and section.');
    } elseif (isset($_POST['remove_reg'])) {
        $reg = request_string('remove_reg', 80);
        if (delete_event_attendance($conn, $eventId, $reg)) {
            log_scout_activity($conn, $reg, 'event.attendance.remove', 'Removed from event: ' . $event['title'], [
                'event_id' => $eventId,
            ]);
            flash_set('success', 'Removed ' . $reg . ' from this event.');
        } else {
            flash_set('danger', 'Could not remove attendance.');
        }
    } elseif (!access_reg_in_scope($conn, request_string('sc_RegNo', 80))) {
        flash_set('danger', 'You can only mark attendance for scouts of your own group and section.');
    } else {
        $reg = request_string('sc_RegNo', 80);
        $status = request_enum('status', ['registered', 'attended', 'absent', 'excused'], 'attended');
        $nightsRaw = request_string('nights_camped', 10);
        $nights = $nightsRaw === '' ? null : request_int('nights_camped', 0);
        $result = upsert_event_attendance($conn, $eventId, $reg, $status, $nights, current_username());
        if ($result['ok']) {
            log_scout_activity($conn, $reg, 'event.attendance', 'Attendance for ' . $event['title'] . ': ' . $status, [
                'event_id' => $eventId,
                'nights' => $nights,
            ]);
            flash_set('success', 'Saved participation for ' . $reg . ' — it will show on their scout profile.');
        } else {
            flash_set('danger', $result['error'] ?? 'Could not save attendance.');
        }
    }
    header('Location: EventAttendance.php?id=' . $eventId);
    exit();
}

$attendance = fetch_event_attendance($conn, $eventId, access_scout_scope_sql('s'));
$scoutOptions = fetch_active_scout_options($conn, 2000, access_scout_scope_sql());
$already = [];
foreach ($attendance as $row) {
    $already[(string) $row['sc_RegNo']] = true;
}
$defaultNights = ((int) ($event['is_night_stay'] ?? 0) === 1) ? (int) ($event['nights_count'] ?? 0) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Event attendance</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo h_upper($event['title']); ?></h2>
            <p class="lede">
                Add scouts who took part — their profile will list this event.
                <?php echo h(fmt_date($event['starts_on'])); ?>
                <?php if (!empty($event['ends_on'])): ?> – <?php echo h(fmt_date($event['ends_on'])); ?><?php endif; ?>
                <?php if (!empty($event['location'])): ?> · <?php echo h($event['location']); ?><?php endif; ?>
                <?php if ((int) ($event['is_night_stay'] ?? 0) === 1): ?> · <?php echo (int) $event['nights_count']; ?> night(s)<?php endif; ?>
            </p>
        </div>
        <a class="btn btn-secondary" href="Events.php<?php echo $canManageEvents ? '?edit=' . (int) $eventId : ''; ?>">Back to event<?php echo $canManageEvents ? '' : 's'; ?></a>
    </div>
    <?php render_flash($flash); ?>

    <form method="post" class="ks-sheet" data-attendance-form>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="event_id" value="<?php echo (int) $eventId; ?>">
        <h3 style="margin-top:0;">Add scout to this event</h3>
        <div class="row g-3 align-items-end">
            <div class="col-md-5">
                <label class="form-label">Scout *</label>
                <select class="form-select" name="sc_RegNo" required data-ks-select>
                    <option value="">Search scout by name or reg. no</option>
                    <?php foreach ($scoutOptions as $opt): ?>
                        <?php if (isset($already[$opt['sc_RegNo']])) {
                            continue;
                        } ?>
                        <option value="<?php echo h($opt['sc_RegNo']); ?>">
                            <?php echo h($opt['label'] . (!empty($opt['sc_Section']) ? ' · ' . $opt['sc_Section'] : '')); ?>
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
                <input type="number" class="form-control" name="nights_camped" min="0" max="60" value="<?php echo $defaultNights; ?>">
            </div>
            <div class="col-md-3">
                <button class="btn btn-primary" type="submit">Add to event</button>
            </div>
            <div class="col-12 form-security" id="attendanceHumanCheck"><?php echo turnstile_widget('event-attendance'); ?></div>
        </div>
    </form>

    <div class="ks-page-head" style="margin-top:1rem;">
        <div>
            <h3 style="margin:0;">Participants (<?php echo count($attendance); ?>)</h3>
            <p class="hint" style="margin:0.25rem 0 0;">These scouts show this event on their profile / report.</p>
        </div>
    </div>
    <div class="table-responsive ks-sheet p-0">
        <table class="table table-striped mb-0" data-ks-table data-export-title="Event attendance" data-page-length="10">
            <thead>
            <tr>
                <th>Reg. No</th>
                <th>Name</th>
                <th>Section</th>
                <th>Group</th>
                <th>Status</th>
                <th>Nights</th>
                <th class="no-export no-sort no-print"></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($attendance as $row): ?>
                <tr>
                    <td><?php echo h($row['sc_RegNo']); ?></td>
                    <td><?php echo h_upper(trim(($row['sc_firstName'] ?? '') . ' ' . ($row['sc_lastName'] ?? ''))); ?></td>
                    <td><?php echo h($row['sc_Section'] ?? ''); ?></td>
                    <td><?php echo h($row['sc_Group'] ?? ''); ?></td>
                    <td><?php echo h(ucfirst((string) $row['status'])); ?></td>
                    <td><?php echo (int) ($row['nights_camped'] ?? 0); ?></td>
                    <td class="no-export no-print text-nowrap">
                        <a class="btn btn-sm btn-secondary" href="ScoutReport.php?reg=<?php echo urlencode($row['sc_RegNo']); ?>">Profile</a>
                        <form method="post" class="d-inline" data-attendance-form onsubmit="return confirm('Remove this scout from the event?');">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="remove_reg" value="<?php echo h($row['sc_RegNo']); ?>">
                            <button class="btn btn-sm btn-outline-danger" type="submit">Remove</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_datatable_scripts(); ?>
<script>
(function () {
  document.querySelectorAll('[data-attendance-form]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      var host = document.getElementById('attendanceHumanCheck');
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
  });
})();
</script>
</body>
</html>
<?php
$conn->close();
$conn_wdb->close();
