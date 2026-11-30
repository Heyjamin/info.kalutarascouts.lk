<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_staff();

$reg = request_string('reg', 80, 'GET');
if ($reg === '') {
    $reg = request_string('reg', 80);
}
$scout = null;
$awards = [];
$profs = [];
$error = '';

$flash = flash_pull();
$canWrite = role_can_write(app_role());
$eventsList = [];

if ($canWrite && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_scout_event'])) {
    $guardError = null;
    if (!form_guard('scout-event', $guardError)) {
        flash_set('danger', $guardError ?? 'Security check failed.');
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
    if (!$scout) {
        $error = 'No scout found for that registration number.';
    } else {
        $awards = fetch_scout_award_records($conn, $reg);
        $profs = fetch_scout_proficiency_records($conn, $reg);
        $guardians = fetch_scout_guardians($conn, $reg);
        $scoutEvents = fetch_scout_events($conn, $reg);
        $totalNights = scout_total_camping_nights($conn, $reg);
        if ($canWrite) {
            $eventsList = fetch_events($conn, 300);
        }
    }
}
$guardians = $guardians ?? [];
$scoutEvents = $scoutEvents ?? [];
$totalNights = $totalNights ?? 0;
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
            <?php if ($scout && $canWrite): ?>
                <a class="btn btn-primary" href="AssignAward.php?reg=<?php echo urlencode($scout['sc_RegNo']); ?>">Assign award</a>
                <a class="btn btn-secondary" href="AssignProficiency.php?reg=<?php echo urlencode($scout['sc_RegNo']); ?>">Assign badge</a>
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
        <?php if ($canWrite): ?>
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
                                    <?php echo h($ev['title'] . ' · ' . fmt_date($ev['starts_on'] ?? '')); ?>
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

        <div class="scout-report">
            <div class="brand-mark" style="color:var(--ink);">
                <img src="<?php echo h(brand_logo_url('192')); ?>" alt="" width="44" height="44">
                <span class="brand-mark-text">
                    <strong>Youth scout record</strong>
                    <small><?php echo h(brand_org_name()); ?></small>
                </span>
            </div>
            <h1><?php echo h($scout['sc_firstName'] . ' ' . $scout['sc_lastName']); ?></h1>
            <p><strong><?php echo h($scout['sc_RegNo']); ?></strong> · <?php echo h($scout['sc_Section'] ?? ''); ?> · <?php echo h($scout['sc_Group'] ?? ''); ?></p>
            <div class="report-meta">
                <div><strong>Date of birth:</strong> <?php echo h(fmt_date($scout['sc_DOB'] ?? '')); ?></div>
                <div><strong>Gender:</strong> <?php echo h($scout['sc_Gender'] ?? ''); ?></div>
                <div><strong>Joined:</strong> <?php echo h(fmt_date($scout['sc_JoinDate'] ?? '')); ?></div>
                <div><strong>Phone:</strong> <?php echo h($scout['sc_Telephone'] ?? ''); ?></div>
                <div><strong>Email:</strong> <?php echo h($scout['sc_Email'] ?? ''); ?></div>
                <div><strong>Highest award:</strong> <?php echo h($scout['sc_highestAwd'] ?? ''); ?></div>
                <div><strong>Total camping nights:</strong> <?php echo (int) $totalNights; ?></div>
            </div>
            <?php if (!empty($scout['sc_Address'])): ?>
                <p><strong>Address:</strong><br><?php echo nl2br(h($scout['sc_Address'])); ?></p>
            <?php endif; ?>

            <h3 class="report-h">Guardians</h3>
            <?php if (!$guardians): ?>
                <p class="text-muted">No guardian records for this scout.</p>
            <?php else: ?>
                <table class="table table-sm report-table">
                    <thead><tr><th>Name</th><th>Relation</th><th>Phone</th><th>Email</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($guardians as $g): ?>
                        <tr>
                            <td><?php echo h($g['full_name']); ?></td>
                            <td><?php echo h($g['relation'] ?? ''); ?></td>
                            <td><?php echo h($g['phone'] ?? ''); ?></td>
                            <td><?php echo h($g['email'] ?? ''); ?></td>
                            <td><?php echo !empty($g['is_primary']) ? 'Primary' : (!empty($g['is_emergency']) ? 'Emergency' : ''); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <?php render_scout_events_section($scoutEvents, (int) $totalNights, true); ?>

            <?php
            render_programme_section('Awards', $awards, (string) ($scout['sc_DOB'] ?? ''), 'No awards recorded.');
            render_programme_section('Proficiency badges', $profs, (string) ($scout['sc_DOB'] ?? ''), 'No proficiency badges recorded.');
            ?>
        </div>
    <?php endif; ?>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<script>
(function () {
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
