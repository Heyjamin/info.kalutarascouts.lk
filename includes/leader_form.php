<?php
/**
 * Shared input handling + form fields for CreateLeader.php / UpdateLeader.php
 * (sc_master leaders table).
 */

function leader_sections()
{
    return ['Administration', 'Cub Scout', 'Junior Scout', 'Senior Scout', 'Rover Scout'];
}

/** Read and trim leader fields from $_POST */
function leader_input_from_post()
{
    $fields = [
        'scm_RegNo', 'scm_firstName', 'scm_lastName', 'scm_Address', 'scm_Telephone', 'scm_Email',
        'scm_DOB', 'scm_Gender', 'scm_JoinDate', 'scm_Section', 'scm_ScPosition', 'scm_Group',
    ];
    $in = [];
    foreach ($fields as $f) {
        $in[$f] = trim($_POST[$f] ?? '');
    }
    foreach (['scm_firstName', 'scm_lastName', 'scm_Address'] as $upperField) {
        $in[$upperField] = upper_text($in[$upperField]);
    }
    if ($in['scm_Section'] === '') {
        $in['scm_Section'] = 'Administration';
    }
    return $in;
}

function leader_empty_input()
{
    return [
        'scm_RegNo' => '', 'scm_firstName' => '', 'scm_lastName' => '', 'scm_Address' => '',
        'scm_Telephone' => '', 'scm_Email' => '', 'scm_DOB' => '', 'scm_Gender' => '',
        'scm_JoinDate' => '', 'scm_Section' => 'Administration', 'scm_ScPosition' => '', 'scm_Group' => '',
    ];
}

/**
 * @param int $excludeId scm_Id to ignore in the duplicate warrant check (0 for create)
 * @return array field => message
 */
function validate_leader_input(mysqli $conn, array $in, array $positionNames, array $groupNames, $excludeId = 0)
{
    $errors = [];

    if ($in['scm_firstName'] === '') {
        $errors['scm_firstName'] = "First name is required";
    }
    if ($in['scm_lastName'] === '') {
        $errors['scm_lastName'] = "Last name is required";
    }
    if ($in['scm_Telephone'] === '') {
        $errors['scm_Telephone'] = "Contact number is required";
    } elseif (!valid_phone($in['scm_Telephone'])) {
        $errors['scm_Telephone'] = "Contact number must be 9-11 digits (optional leading +)";
    }
    if ($in['scm_Email'] === '') {
        $errors['scm_Email'] = "Email is required";
    } elseif (!filter_var($in['scm_Email'], FILTER_VALIDATE_EMAIL)) {
        $errors['scm_Email'] = "Email is invalid";
    }
    if ($in['scm_JoinDate'] === '') {
        $errors['scm_JoinDate'] = "Date of joined is required";
    } elseif (!valid_date($in['scm_JoinDate'])) {
        $errors['scm_JoinDate'] = "Date of joined is invalid";
    }
    if ($in['scm_DOB'] !== '' && !valid_date($in['scm_DOB'])) {
        $errors['scm_DOB'] = "Date of birth is invalid";
    }
    if ($in['scm_Gender'] !== '' && !in_array($in['scm_Gender'], ['Male', 'Female'], true)) {
        $errors['scm_Gender'] = "Invalid gender";
    }
    if ($in['scm_ScPosition'] === '') {
        $errors['scm_ScPosition'] = "Position is required";
    } elseif (!in_array($in['scm_ScPosition'], $positionNames, true)) {
        $errors['scm_ScPosition'] = "Please select a valid position";
    }
    if ($in['scm_Group'] === '') {
        $errors['scm_Group'] = "Group is required";
    } elseif (!in_array($in['scm_Group'], $groupNames, true)) {
        $errors['scm_Group'] = "Please select a valid group";
    }
    if ($in['scm_RegNo'] === '') {
        $errors['scm_RegNo'] = "Warrant number is required";
    } elseif (strlen($in['scm_RegNo']) > 50) {
        $errors['scm_RegNo'] = "Warrant number is too long";
    } else {
        $stmt = $conn->prepare("SELECT scm_Id FROM sc_master WHERE scm_RegNo = ? AND scm_Id <> ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("si", $in['scm_RegNo'], $excludeId);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > 0) {
                $errors['scm_RegNo'] = "A leader with this warrant number already exists";
            }
            $stmt->close();
        }
    }

    return $errors;
}

function leader_error($errors, $field)
{
    if (isset($errors[$field])) {
        echo '<small class="text-danger d-block">' . h($errors[$field]) . '</small>';
    }
}

/**
 * Render the form inputs.
 * @param array $in      current values (keys from leader_empty_input())
 * @param array $positions rows from fetch_positions()
 * @param array $groups    rows from fetch_scout_groups()
 */
function render_leader_fields(array $in, array $errors, array $positions, array $groups)
{
    $positionNames = array_column($positions, 'scmp_Name');
    $groupNames = array_column($groups, 'scg_Name');
    $sections = leader_sections();
    if ($in['scm_Section'] !== '' && !in_array($in['scm_Section'], $sections, true)) {
        $sections[] = $in['scm_Section'];
    }
    ?>
    <div class="mb-2">
        <label for="scm_firstName">First Name</label>
        <input type="text" name="scm_firstName" id="scm_firstName" class="form-control ks-upper"
            value="<?php echo h_upper($in['scm_firstName']); ?>" required>
        <?php leader_error($errors, 'scm_firstName'); ?>
    </div>
    <div class="mb-2">
        <label for="scm_lastName">Last Name</label>
        <input type="text" name="scm_lastName" id="scm_lastName" class="form-control ks-upper"
            value="<?php echo h_upper($in['scm_lastName']); ?>" required>
        <?php leader_error($errors, 'scm_lastName'); ?>
    </div>
    <div class="mb-2">
        <label for="scm_Telephone">Contact Number</label>
        <input type="text" name="scm_Telephone" id="scm_Telephone" class="form-control"
            value="<?php echo h($in['scm_Telephone']); ?>" required>
        <?php leader_error($errors, 'scm_Telephone'); ?>
    </div>
    <div class="mb-2">
        <label for="scm_Email">Email</label>
        <input type="email" name="scm_Email" id="scm_Email" class="form-control"
            value="<?php echo h($in['scm_Email']); ?>" required>
        <?php leader_error($errors, 'scm_Email'); ?>
    </div>
    <div class="mb-2">
        <label for="scm_Address">Address (optional)</label>
        <textarea name="scm_Address" id="scm_Address" rows="2"
            class="form-control ks-upper"><?php echo h_upper($in['scm_Address']); ?></textarea>
    </div>
    <div class="mb-2">
        <label for="scm_DOB">Date of Birth (optional)</label>
        <input type="date" name="scm_DOB" id="scm_DOB" class="form-control"
            value="<?php echo h($in['scm_DOB']); ?>">
        <?php leader_error($errors, 'scm_DOB'); ?>
    </div>
    <div class="mb-2">
        <label for="scm_Gender">Gender (optional)</label>
        <select name="scm_Gender" id="scm_Gender" class="form-control">
            <option value="">Select Gender</option>
            <option value="Male" <?php if ($in['scm_Gender'] === 'Male') echo 'selected'; ?>>Male</option>
            <option value="Female" <?php if ($in['scm_Gender'] === 'Female') echo 'selected'; ?>>Female</option>
        </select>
        <?php leader_error($errors, 'scm_Gender'); ?>
    </div>
    <div class="mb-2">
        <label for="scm_JoinDate">Date of Joined</label>
        <input type="date" name="scm_JoinDate" id="scm_JoinDate" class="form-control"
            value="<?php echo h($in['scm_JoinDate']); ?>" required>
        <?php leader_error($errors, 'scm_JoinDate'); ?>
    </div>
    <div class="mb-2">
        <label for="scm_Section">Section</label>
        <select name="scm_Section" id="scm_Section" class="form-control">
            <?php foreach ($sections as $section): ?>
                <option value="<?php echo h($section); ?>" <?php if ($in['scm_Section'] === $section) echo 'selected'; ?>>
                    <?php echo h($section); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="mb-2">
        <label for="scm_ScPosition">Position</label>
        <select name="scm_ScPosition" id="scm_ScPosition" class="form-control" required>
            <option value="">Select Position</option>
            <?php if ($in['scm_ScPosition'] !== '' && !in_array($in['scm_ScPosition'], $positionNames, true)): ?>
                <option value="<?php echo h($in['scm_ScPosition']); ?>" selected>
                    <?php echo h($in['scm_ScPosition']); ?> (not in position list)
                </option>
            <?php endif; ?>
            <?php foreach ($positions as $position): ?>
                <option value="<?php echo h($position['scmp_Name']); ?>"
                    <?php if ($in['scm_ScPosition'] === $position['scmp_Name']) echo 'selected'; ?>>
                    <?php echo h($position['scmp_Name']); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?php leader_error($errors, 'scm_ScPosition'); ?>
    </div>
    <div class="mb-2">
        <label for="scm_Group">Group</label>
        <select name="scm_Group" id="scm_Group" class="form-control" required>
            <option value="">Select Group</option>
            <?php if ($in['scm_Group'] !== '' && !in_array($in['scm_Group'], $groupNames, true)): ?>
                <option value="<?php echo h($in['scm_Group']); ?>" selected>
                    <?php echo h($in['scm_Group']); ?> (not in group list)
                </option>
            <?php endif; ?>
            <?php foreach ($groups as $group): ?>
                <option value="<?php echo h($group['scg_Name']); ?>"
                    <?php if ($in['scm_Group'] === $group['scg_Name']) echo 'selected'; ?>>
                    <?php echo h($group['scg_RegNo'] . ' - ' . $group['scg_Name']); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?php leader_error($errors, 'scm_Group'); ?>
    </div>
    <div class="mb-3">
        <label for="scm_RegNo">Warrant Number</label>
        <input type="text" name="scm_RegNo" id="scm_RegNo" class="form-control"
            value="<?php echo h($in['scm_RegNo']); ?>" required>
        <?php leader_error($errors, 'scm_RegNo'); ?>
    </div>
    <?php
}
