<?php
// Start the session
session_start();

// Include the header navigation and database configuration

include '../config.php';

// Check if the user is logged in
if (!isset($_SESSION['user_id'])) {
    // User is not logged in, redirect to the login page
    header('Location: /pages/Login.php');
    exit();
}

// Check if the logged-in user is an admin
$user_id = $_SESSION['user_id'];
$sql = "SELECT role FROM users WHERE user_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$stmt->bind_result($role);
$stmt->fetch();
$stmt->close();

if ($role !== 'admin') {
    // User is not an admin, redirect or show error
    header('Location: /pages/unauthorized.php');
    exit();
}

// Initialize variables and error array
$errors = [];
$username = "";
$password = "";
$confirm_password = "";
$first_name = "";
$last_name = "";
$email = "";
$contact_number = "";
$role = "";
$group_id = "";

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = $_POST['username'];
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $first_name = $_POST['first_name'];
    $last_name = $_POST['last_name'];
    $email = $_POST['email'];
    $contact_number = $_POST['contact_number'];
    $role = $_POST['role'];
    $group_id = $_POST['group_id'];

    // Validate inputs
    if (empty($username)) {
        $errors['username'] = "Username is required";
    } elseif (strlen($username) < 4) {
        $errors['username'] = "Username must be at least 4 characters long";
    }

    if (empty($password)) {
        $errors['password'] = "Password is required";
    } elseif (strlen($password) < 6) {
        $errors['password'] = "Password must be at least 6 characters long";
    }

    if (empty($confirm_password)) {
        $errors['confirm_password'] = "Confirm password is required";
    } elseif ($password !== $confirm_password) {
        $errors['confirm_password'] = "Passwords do not match";
    }

    if (empty($email)) {
        $errors['email'] = "Email is required";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = "Invalid email format";
    }

    if (empty($role)) {
        $errors['role'] = "Role is required";
    }

    // If no errors, insert into database
    if (empty($errors)) {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);

        $sql = "INSERT INTO users (username, password, first_name, last_name, email, contact_number, role, group_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssssssi", $username, $hashed_password, $first_name, $last_name, $email, $contact_number, $role, $group_id);

        if ($stmt->execute()) {
            header("Location: users.php");
            exit();
        } else {
            echo "Error: " . $stmt->error;
        }
    }
}

// Fetch groups for the dropdown
$groups = [];
$groupSql = "SELECT group_id, group_name FROM scout_groups";
$groupResult = $conn->query($groupSql);
while ($row = $groupResult->fetch_assoc()) {
    $groups[] = $row;
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="../css/css/bootstrap.min.css">
    <title>Create New User</title>
    <style>
        .form-container {
            max-width: 600px;
            margin: 50px auto;
            padding: 20px;
            background-color: white;
            border-radius: 8px;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
        }

        .form-container .form-group {
            margin-bottom: 15px;
        }

        .form-container .form-control {
            height: 45px;
        }
    </style>
</head>

<body>
    <?php
    include '../components/HeaderNav.php';
    ?>
    <div class="container">
        <div class="form-container">
            <form method="post">
                <h2>Create New User</h2>
                <div class="form-group">
                    <label>Username</label>
                    <input type="text" name="username" placeholder="Enter Username" class="form-control"
                        value="<?php echo htmlspecialchars($username); ?>" />
                    <?php if (isset($errors['username'])): ?>
                        <small class="text-danger"><?php echo $errors['username']; ?></small>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label>Password</label>
                    <input type="password" name="password" placeholder="Enter Password" class="form-control" />
                    <?php if (isset($errors['password'])): ?>
                        <small class="text-danger"><?php echo $errors['password']; ?></small>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label>Confirm Password</label>
                    <input type="password" name="confirm_password" placeholder="Confirm Password"
                        class="form-control" />
                    <?php if (isset($errors['confirm_password'])): ?>
                        <small class="text-danger"><?php echo $errors['confirm_password']; ?></small>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label>First Name</label>
                    <input type="text" name="first_name" placeholder="Enter First Name" class="form-control"
                        value="<?php echo htmlspecialchars($first_name); ?>" />
                    <?php if (isset($errors['first_name'])): ?>
                        <small class="text-danger"><?php echo $errors['first_name']; ?></small>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label>Last Name</label>
                    <input type="text" name="last_name" placeholder="Enter Last Name" class="form-control"
                        value="<?php echo htmlspecialchars($last_name); ?>" />
                    <?php if (isset($errors['last_name'])): ?>
                        <small class="text-danger"><?php echo $errors['last_name']; ?></small>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label>Email</label>
                    <input type="email" name="email" placeholder="Enter Email" class="form-control"
                        value="<?php echo htmlspecialchars($email); ?>" />
                    <?php if (isset($errors['email'])): ?>
                        <small class="text-danger"><?php echo $errors['email']; ?></small>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label>Contact Number</label>
                    <input type="text" name="contact_number" placeholder="Enter Contact Number" class="form-control"
                        value="<?php echo htmlspecialchars($contact_number); ?>" />
                    <?php if (isset($errors['contact_number'])): ?>
                        <small class="text-danger"><?php echo $errors['contact_number']; ?></small>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label>Role</label>
                    <select name="role" class="form-control">
                        <option value="">Select Role</option>
                        <option value="admin" <?php if ($role == "admin")
                            echo "selected"; ?>>Admin</option>
                        <option value="officer" <?php if ($role == "officer")
                            echo "selected"; ?>>Officer</option>
                        <option value="badge_examiner" <?php if ($role == "badge_examiner")
                            echo "selected"; ?>>Badge
                            Examiner</option>
                    </select>
                    <?php if (isset($errors['role'])): ?>
                        <small class="text-danger"><?php echo $errors['role']; ?></small>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label>Group</label>
                    <select name="group_id" class="form-control">
                        <option value="">Select Group</option>
                        <?php foreach ($groups as $group): ?>
                            <option value="<?php echo $group['group_id']; ?>" <?php if ($group_id == $group['group_id'])
                                   echo "selected"; ?>>
                                <?php echo $group['group_name']; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['group_id'])): ?>
                        <small class="text-danger"><?php echo $errors['group_id']; ?></small>
                    <?php endif; ?>
                </div>
                <button class="btn btn-success" type="submit">
                    Create
                </button>
            </form>
        </div>
    </div>
    <?php include '../components/Footer.php'; ?>
    <script src="https://code.jquery.com/jquery-3.5.1.min.js"></script>
    <script src="../css/js/bootstrap.bundle.min.js"></script>
</body>

</html>

<?php $conn->close(); ?>