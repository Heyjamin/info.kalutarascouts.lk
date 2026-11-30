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
} elseif ($role !== 'admin') {
    header('Location: /pages/unauthorized.php');
    exit();
}

$errors = [];
$username = "";
$first_name = "";
$last_name = "";
$email = "";
$contact_number = "";
$role = "";
$group_id = "";

if (isset($_GET['user_id'])) {
    $user_id = $_GET['user_id'];

    // Fetch existing data
    $sql = "SELECT username, first_name, last_name, email, contact_number, role, group_id FROM users WHERE user_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stmt->bind_result($username, $first_name, $last_name, $email, $contact_number, $role, $group_id);
    
    if ($stmt->fetch()) {
        // Data fetched into variables
    } else {
        echo "User not found";
        exit();
    }
    $stmt->close();
}

// Fetch scout groups for the dropdown
$sql = "SELECT group_id, group_name FROM scout_groups";
$result = $conn->query($sql);
$scout_groups = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $scout_groups[] = $row;
    }
}

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = $_POST['username'];
    $first_name = $_POST['first_name'];
    $last_name = $_POST['last_name'];
    $email = $_POST['email'];
    $contact_number = $_POST['contact_number'];
    $role = $_POST['role'];
    $group_id = $_POST['group_id'];

    // Validation
    if (empty($first_name)) {
        $errors['first_name'] = "First name is required";
    }
    if (empty($last_name)) {
        $errors['last_name'] = "Last name is required";
    }
    if (empty($email)) {
        $errors['email'] = "Email is required";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = "Email is invalid";
    }
    if (empty($contact_number)) {
        $errors['contact_number'] = "Contact number is required";
    } elseif (!preg_match("/^0\d{9}$/", $contact_number)) {
        $errors['contact_number'] = "Contact number must be 10 digits and start with 0";
    }
    if (empty($role)) {
        $errors['role'] = "Role is required";
    }
    if (empty($group_id)) {
        $errors['group_id'] = "Group is required";
    }

    // If no errors, update the database
    if (empty($errors)) {
        $sql = "UPDATE users SET first_name = ?, last_name = ?, email = ?, contact_number = ?, role = ?, group_id = ? WHERE user_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssssssi", $first_name, $last_name, $email, $contact_number, $role, $group_id, $user_id);

        if ($stmt->execute()) {
            header("Location: Users.php");
            exit();
        } else {
            echo "Error: " . $stmt->error;
        }
        $stmt->close();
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
    <title>Edit User</title>
</head>

<body>
    <?php include '../components/HeaderNav.php'; ?>
    <div class="d-flex vh-100 bg-light justify-content-center align-items-center">
        <div class="container">
            <h2>Edit User</h2>
            <form method="post">
                <div class="mb-2">
                    <label>Username</label>
                    <input type="text" name="username" class="form-control"
                        value="<?php echo htmlspecialchars($username); ?>" readonly />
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
                    <label>Email</label>
                    <input type="email" name="email" placeholder="Enter Email" class="form-control"
                        value="<?php echo htmlspecialchars($email); ?>" />
                    <?php if (isset($errors['email'])): ?>
                        <small class="text-danger"><?php echo $errors['email']; ?></small>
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
                    <label>Role</label>
                    <select name="role" class="form-control">
                        <option value="">Select Role</option>
                        <option value="admin" <?php if ($role == "admin") echo "selected"; ?>>Admin</option>
                        <option value="officer" <?php if ($role == "officer") echo "selected"; ?>>Officer</option>
                        <option value="guest" <?php if ($role == "guest") echo "selected"; ?>>Guest</option>
                    </select>
                    <?php if (isset($errors['role'])): ?>
                        <small class="text-danger"><?php echo $errors['role']; ?></small>
                    <?php endif; ?>
                </div>
                <div class="mb-2">
                    <label>Group</label>
                    <select name="group_id" class="form-control">
                        <option value="">Select Group</option>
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
                <button type="submit" class="btn btn-success">Update</button>
            </form>
        </div>
    </div>
    <?php include '../components/Footer.php'; ?>
    <script src="https://code.jquery.com/jquery-3.5.1.min.js"></script>
    <script src="../css/js/bootstrap.bundle.min.js"></script>
</body>

</html>

<?php
// Close the connection
$conn->close();
?>
