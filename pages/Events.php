<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_attendance_marker();
ensure_events_schema($conn);
$canManageEvents = access_can_manage_events();

$flash = flash_pull();
$editId = request_int('edit', 0, 'GET');
$form = [
    'id' => 0,
    'title' => '',
    'location' => '',
    'description' => '',
    'starts_on' => date('Y-m-d'),
    'ends_on' => date('Y-m-d'),
    'is_night_stay' => 0,
    'nights_count' => 1,
    'event_type' => 'camp',
];

if ($canManageEvents && $editId > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $row = get_event($conn, $editId);
    if ($row) {
        $form = [
            'id' => (int) $row['id'],
            'title' => (string) $row['title'],
            'location' => (string) ($row['location'] ?? ''),
            'description' => (string) ($row['description'] ?? ''),
            'starts_on' => (string) $row['starts_on'],
            'ends_on' => (string) ($row['ends_on'] ?? $row['starts_on']),
            'is_night_stay' => (int) ($row['is_night_stay'] ?? 0),
            'nights_count' => (int) ($row['nights_count'] ?? 1),
            'event_type' => (string) ($row['event_type'] ?? 'camp'),
        ];
    }
}

if ($canManageEvents && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_event'])) {
    $guardError = null;
    if (!form_guard('events', $guardError)) {
        flash_set('danger', $guardError ?? 'Security check failed.');
    } else {
        $payload = [
            'id' => request_int('id', 0),
            'title' => upper_text(request_string('title', 200)),
            'location' => request_string('location', 200),
            'description' => request_string('description', 2000),
            'starts_on' => request_date('starts_on'),
            'ends_on' => request_date('ends_on'),
            'is_night_stay' => isset($_POST['is_night_stay']) ? 1 : 0,
            'nights_count' => request_int('nights_count', 0),
            'event_type' => request_string('event_type', 80),
        ];
        $result = upsert_event($conn, $payload, current_username());
        if ($result['ok']) {
            log_scout_activity($conn, null, 'event.save', 'Event saved: ' . $payload['title'], ['event_id' => $result['id']]);
            flash_set('success', 'Event saved.');
            header('Location: Events.php?edit=' . (int) $result['id']);
            exit();
        }
        flash_set('danger', $result['error'] ?? 'Could not save event.');
        $form = array_merge($form, $payload);
    }
}

$events = fetch_events($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Events</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('calendar-days', 'ks-icon', 20); ?> District events</h2>
            <p class="lede"><?php echo $canManageEvents ? 'Create camps and activities, then open Attendance to add scouts. Participation appears on each scout’s profile.' : 'Open an event and mark attendance for the scouts of your own group and section.'; ?></p>
        </div>
    </div>
    <?php render_flash($flash); ?>

    <?php if ($canManageEvents): ?>
    <form method="post" class="ks-sheet">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="id" value="<?php echo (int) $form['id']; ?>">
        <h3 style="margin-top:0;"><?php echo ks_icon($form['id'] ? 'pen-line' : 'calendar-plus', 'ks-icon', 18); ?> <?php echo $form['id'] ? 'Update event' : 'Add event'; ?></h3>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Event name *</label>
                <input class="form-control ks-upper" name="title" value="<?php echo h_upper($form['title']); ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Type</label>
                <select class="form-select" name="event_type">
                    <?php foreach (['camp' => 'Camp', 'hike' => 'Hike', 'course' => 'Course', 'ceremony' => 'Ceremony', 'other' => 'Other'] as $k => $lab): ?>
                        <option value="<?php echo h($k); ?>" <?php echo $form['event_type'] === $k ? 'selected' : ''; ?>><?php echo h($lab); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Venue</label>
                <input class="form-control" name="location" value="<?php echo h($form['location']); ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label">Date from *</label>
                <input type="date" class="form-control" name="starts_on" value="<?php echo h($form['starts_on']); ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Date to</label>
                <input type="date" class="form-control" name="ends_on" value="<?php echo h($form['ends_on']); ?>">
            </div>
            <div class="col-md-3">
                <label class="form-check" style="margin-top:1.7rem;">
                    <input class="form-check-input" type="checkbox" name="is_night_stay" id="is_night_stay" value="1" <?php echo (int) $form['is_night_stay'] === 1 ? 'checked' : ''; ?>>
                    <span class="form-check-label">Night stay / camping</span>
                </label>
            </div>
            <div class="col-md-3" id="nightsWrap">
                <label class="form-label">Number of nights</label>
                <input type="number" class="form-control" name="nights_count" min="0" max="60" value="<?php echo (int) $form['nights_count']; ?>">
            </div>
            <div class="col-12">
                <label class="form-label">Description</label>
                <textarea class="form-control" name="description" rows="3"><?php echo h($form['description']); ?></textarea>
            </div>
            <div class="col-12 form-security"></div>
            <div class="col-12 ks-auth-actions">
                <button class="btn btn-success" type="submit" name="save_event" value="1"><?php echo $form['id'] ? 'Save event' : 'Add event'; ?></button>
                <?php if ($form['id']): ?>
                    <a class="btn btn-primary" href="EventAttendance.php?id=<?php echo (int) $form['id']; ?>">Attendance</a>
                    <a class="btn btn-secondary" href="Events.php">New</a>
                <?php endif; ?>
            </div>
        </div>
    </form>
    <?php endif; ?>

    <div class="table-responsive ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1" data-export-title="Events" data-page-length="10" data-order-col="3" data-order-dir="desc">
            <thead>
            <tr>
                <th>Event</th>
                <th>Venue</th>
                <th>From</th>
                <th>To</th>
                <th>Nights</th>
                <th class="no-export no-sort no-print"></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($events as $row): ?>
                <tr>
                    <td><strong><?php echo h_upper($row['title']); ?></strong></td>
                    <td><?php echo h($row['location'] ?? ''); ?></td>
                    <td data-order="<?php echo h($row['starts_on']); ?>"><?php echo h(fmt_date($row['starts_on'])); ?></td>
                    <td data-order="<?php echo h($row['ends_on'] ?? ''); ?>"><?php echo h(fmt_date($row['ends_on'] ?? '')); ?></td>
                    <td><?php echo (int) ($row['is_night_stay'] ?? 0) === 1 ? (int) ($row['nights_count'] ?? 0) : '—'; ?></td>
                    <td class="no-export no-print text-nowrap">
                        <?php if ($canManageEvents): ?><a class="btn btn-sm btn-secondary" href="Events.php?edit=<?php echo (int) $row['id']; ?>">Edit</a><?php endif; ?>
                        <a class="btn btn-sm btn-primary" href="EventAttendance.php?id=<?php echo (int) $row['id']; ?>">Attendance</a>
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
  var box = document.getElementById('is_night_stay');
  var wrap = document.getElementById('nightsWrap');
  function sync() {
    if (!box || !wrap) return;
    wrap.style.opacity = box.checked ? '1' : '0.45';
  }
  if (box) box.addEventListener('change', sync);
  sync();
})();
</script>
</body>
</html>
<?php $conn->close(); $conn_wdb->close(); ?>
