<?php
// Start the session
session_start();

include '../config.php'; // Database connection

// Check if the user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: /pages/Login.php');
    exit();
}

// Fetch user role from the session or database
$user_id = $_SESSION['user_id'];
$sql = "SELECT role FROM users WHERE user_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$stmt->bind_result($role);
$stmt->fetch();
$stmt->close();

// Redirect based on role
if ($role === 'guest') {
    header('Location: /pages/guest.php');
    exit();
} elseif ($role !== 'admin' && $role !== 'officer') {
    header('Location: /pages/unauthorized.php');
    exit();
}

$errors = [];
$scout_register_number = "";
$first_name = "";
$last_name = "";
$date_of_birth = "";
$gender = "";
$contact_number = "";
$email = "";
$group_id = "";

if (isset($_GET['scout_id'])) {
    $scout_id = $_GET['scout_id'];

    // Fetch existing data
    $sql = "SELECT scout_register_number, first_name, last_name, date_of_birth, gender, contact_number, email, group_id FROM scouts WHERE scout_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $scout_id);
    $stmt->execute();
    $stmt->bind_result($scout_register_number, $first_name, $last_name, $date_of_birth, $gender, $contact_number, $email, $group_id);
    $stmt->fetch();
    $stmt->close();
}

// Fetch scout groups for the dropdown
$sql = "SELECT group_id, group_name FROM scout_groups";
$stmt = $conn->prepare($sql);
$stmt->execute();

// Manually fetch all rows
$scout_groups = [];
$stmt->bind_result($group_id, $group_name);
while ($stmt->fetch()) {
    $scout_groups[] = ['group_id' => $group_id, 'group_name' => $group_name];
}
$stmt->close();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $scout_register_number = $_POST['scout_register_number'];
    $first_name = $_POST['first_name'];
    $last_name = $_POST['last_name'];
    $date_of_birth = $_POST['date_of_birth'];
    $gender = $_POST['gender'];
    $contact_number = $_POST['contact_number'];
    $email = $_POST['email'];
    $group_id = $_POST['group_id'];

    // Validation
    if (empty($first_name)) {
        $errors['first_name'] = "First name is required";
    }
    if (empty($last_name)) {
        $errors['last_name'] = "Last name is required";
    }
    if (empty($date_of_birth)) {
        $errors['date_of_birth'] = "Date of birth is required";
    }
    if (empty($gender)) {
        $errors['gender'] = "Gender is required";
    }
    if (empty($contact_number)) {
        $errors['contact_number'] = "Contact number is required";
    } elseif (!preg_match("/^0\d{9}$/", $contact_number)) {
        $errors['contact_number'] = "Contact number must be 10 digits and start with 0";
    }
    if (empty($email)) {
        $errors['email'] = "Email is required";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = "Email is invalid";
    }
    if (empty($group_id)) {
        $errors['group_id'] = "Scout group is required";
    }

    // If no errors, update the database
    if (empty($errors)) {
        $created_by = $_SESSION['user_id'];
        $created_on = date('Y-m-d');

        $sql = "UPDATE scouts SET first_name = ?, last_name = ?, date_of_birth = ?, gender = ?, contact_number = ?, email = ?, group_id = ?, created_by = ?, created_on = ? WHERE scout_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssssssisi", $first_name, $last_name, $date_of_birth, $gender, $contact_number, $email, $group_id, $created_by, $created_on, $scout_id);

        if ($stmt->execute()) {
            header("Location: Scout.php");
            exit();
        } else {
            echo "Error: " . $stmt->error;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="../css/css/bootstrap.min.css">
    <title>Update Scout</title>
</head>

<body>
    <?php include '../components/HeaderNav.php'; ?>
    <div class="d-flex vh-100 bg-light justify-content-center align-items-center">
        <div class="w-50 bg-white rounded p-3">
            <form method="post">
                <h2>Update Scout</h2>
                <div class="mb-2">
                    <label>Scout Register Number</label>
                    <input type="text" name="scout_register_number" placeholder="Enter Scout Register Number"
                        class="form-control" value="<?php echo htmlspecialchars($scout_register_number); ?>" readonly />
                </div>
                <div class="mb-2">
                    <label>First Name</label>
                    <input type="text" name="first_name" placeholder="Enter First Name" class="form-control"
                        value="<?php echo htmlspecialchars($first_name); ?>" />
                    <?php if (isset($errors['first_name'])): ?>
                        <small class="text-danger"><?php echo $errors['first_name']; ?></small>
                    <?php endif; ?>
                </div>
                <div class="mb-2">
                    <label>Last Name</label>
                    <input type="text" name="last_name" placeholder="Enter Last Name" class="form-control"
                        value="<?php echo htmlspecialchars($last_name); ?>" />
                    <?php if (isset($errors['last_name'])): ?>
                        <small class="text-danger"><?php echo $errors['last_name']; ?></small>
                    <?php endif; ?>
                </div>
                <div class="mb-2">
                    <label>Date of Birth</label>
                    <input type="date" name="date_of_birth" class="form-control"
                        value="<?php echo htmlspecialchars($date_of_birth); ?>" />
                    <?php if (isset($errors['date_of_birth'])): ?>
                        <small class="text-danger"><?php echo $errors['date_of_birth']; ?></small>
                    <?php endif; ?>
                </div>
                <div class="mb-2">
                    <label>Gender</label>
                    <select name="gender" class="form-control">
                        <option value="">Select Gender</option>
                        <option value="Male" <?php if ($gender == "Male") echo "selected"; ?>>Male</option>
                        <option value="Female" <?php if ($gender == "Female") echo "selected"; ?>>Female</option>
                    </select>
                    <?php if (isset($errors['gender'])): ?>
                        <small class="text-danger"><?php echo $errors['gender']; ?></small>
                    <?php endif; ?>
                </div>
                <div class="mb-2">
                    <label>Contact Number</label>
                    <input type="text" name="contact_number" placeholder="Enter Contact Number" class="form-control"
                        value="<?php echo htmlspecialchars($contact_number); ?>" />
                    <?php if (isset($errors['contact_number'])): ?>
                        <small class="text-danger"><?php echo $errors['contact_number']; ?></small>
                    <?php endif; ?>
                </div>
                <div class="mb-2">
                    <label>Email</label>
                    <input type="email" name="email" placeholder="Enter Email" class="form-control"
                        value="<?php echo htmlspecialchars($email); ?>" />
                    <?php if (isset($errors['email'])): ?>
                        <small class="text-danger"><?php echo $errors['email']; ?></small>
                    <?php endif; ?>
                </div>
                <div class="mb-2">
                    <label>Scout Group</label>
                    <select name="group_id" class="form-control">
                        <option value="">Select Scout Group</option>
                        <?php foreach ($scout_groups as $group): ?>
                            <option value="<?php echo $group['group_id']; ?>" <?php if ($group_id == $group['group_id']) echo 'selected'; ?>>
                                <?php echo htmlspecialchars($group['group_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['group_id'])): ?>
                        <small class="text-danger"><?php echo $errors['group_id']; ?></small>
                    <?php endif; ?>
                </div>
                <button class="btn btn-success" type="submit">
                    Update
                </button>
            </form>
        </div>
    </div>
    <script src="../js/js/bootstrap.bundle.min.js"></script>
</body>

</html>

<?php $conn->close(); ?>
