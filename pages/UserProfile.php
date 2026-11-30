<?php
session_start();
include '../config.php';

// Check if the user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: /kalutarascouts/pages/Login.php");
    exit();
}

// Fetch user information
$user_id = $_SESSION['user_id'];

// Redirect guest users away from this page
if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'guest') {
    header('Location: /kalutarascouts/pages/guest.php');
    exit();
}

// Fetch user information
$sql = "SELECT user_id, username, first_name, last_name, email, contact_number, role, group_id FROM users WHERE user_id = ?";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    die("Error preparing statement: " . $conn->error);
}
$stmt->bind_param("i", $user_id);
$stmt->execute();

// Bind result variables
$stmt->bind_result($user_id, $username, $first_name, $last_name, $email, $contact_number, $role, $group_id);
if ($stmt->fetch()) {
    $user = [
        'user_id' => $user_id,
        'username' => $username,
        'first_name' => $first_name,
        'last_name' => $last_name,
        'email' => $email,
        'contact_number' => $contact_number,
        'role' => $role,
        'group_id' => $group_id
    ];
} else {
    die("No user found with ID: $user_id");
}
$stmt->close();

// Fetch group name
$groupSql = "SELECT group_name FROM scout_groups WHERE group_id = ?";
$groupStmt = $conn->prepare($groupSql);
if (!$groupStmt) {
    die("Error preparing group statement: " . $conn->error);
}
$groupStmt->bind_param("i", $user['group_id']);
$groupStmt->execute();

// Bind result variables
$groupStmt->bind_result($group_name);
if ($groupStmt->fetch()) {
    $group = ['group_name' => $group_name];
} else {
    $group = ['group_name' => 'No group found'];
}
$groupStmt->close();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="../css/css/bootstrap.min.css">
    <title>User Profile</title>
</head>

<body>
    <?php include '../components/HeaderNav.php'; ?>
    <div class="container my-5">
        <div class="card">
            <div class="card-header">
                <h2>User Profile</h2>
            </div>
            <div class="card-body">
                <table class="table table-bordered">
                    <tr>
                        <th>Username</th>
                        <td><?php echo htmlspecialchars($user['username']); ?></td>
                    </tr>
                    <tr>
                        <th>First Name</th>
                        <td><?php echo htmlspecialchars($user['first_name']); ?></td>
                    </tr>
                    <tr>
                        <th>Last Name</th>
                        <td><?php echo htmlspecialchars($user['last_name']); ?></td>
                    </tr>
                    <tr>
                        <th>Email</th>
                        <td><?php echo htmlspecialchars($user['email']); ?></td>
                    </tr>
                    <tr>
                        <th>Contact Number</th>
                        <td><?php echo htmlspecialchars($user['contact_number']); ?></td>
                    </tr>
                    <tr>
                        <th>Role</th>
                        <td><?php echo htmlspecialchars($user['role']); ?></td>
                    </tr>
                    <tr>
                        <th>Group</th>
                        <td><?php echo htmlspecialchars($group['group_name']); ?></td>
                    </tr>
                </table>
                <a href="EditProfile.php" class="btn btn-primary">Edit Profile</a>
                <a href="ResetPassword.php" class="btn btn-warning">Reset Password</a>
            </div>
        </div>
    </div>
    <?php include '../components/Footer.php'; ?>
    <script src="https://code.jquery.com/jquery-3.5.1.min.js"></script>
    <script src="../css/js/bootstrap.bundle.min.js"></script>
</body>

</html>

<?php $conn->close(); ?>
