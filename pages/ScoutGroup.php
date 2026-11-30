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

$can_edit = ($role === 'admin' || $role === 'officer');
$can_add_delete = ($role === 'admin');

// Delete group
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_group_id']) && $can_add_delete) {
    $group_id = $_POST['delete_group_id'];
    $sql = "DELETE FROM scout_groups WHERE group_id = ?";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("i", $group_id);
        $stmt->execute();
        $stmt->close();
    } else {
        echo "Error preparing statement: " . $conn->error;
    }
}

// Fetch scout groups
$sql = "SELECT * FROM scout_groups";
$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="../css/css/bootstrap.min.css">
    <title>Scout Groups</title>
</head>

<body>
    <?php include '../components/HeaderNav.php'; ?>
    <div class="d-flex vh-100 bg-light justify-content-center align-items-center">
        <div class="container">
            <h2>Scout Groups</h2>
            <?php if ($can_add_delete): ?>
                <a href="CreateScoutGroup.php" class="btn btn-success mb-3">Add +</a>
            <?php endif; ?>
            <table class="table table-bordered mt-3">
                <thead>
                    <tr>
                        <th>Group Register Number</th>
                        <th>Group Name</th>
                        <th>Location</th>
                        <?php if ($can_edit): ?>
                            <th>Action</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $result->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['group_reg_number']); ?></td>
                            <td><?php echo htmlspecialchars($row['group_name']); ?></td>
                            <td><?php echo htmlspecialchars($row['location']); ?></td>
                            <?php if ($can_edit): ?>
                                <td>
                                    <div class="d-flex">
                                        <a href="UpdateScoutGroup.php?group_id=<?php echo htmlspecialchars($row['group_id']); ?>"
                                            class="btn btn-success">Edit</a>
                                        <?php if ($can_add_delete): ?>
                                            <form method="post"
                                                onsubmit="return confirm('Are you sure you want to delete this group?');"
                                                class="ml-2">
                                                <input type="hidden" name="delete_group_id"
                                                    value="<?php echo htmlspecialchars($row['group_id']); ?>">
                                                <button type="submit" class="btn btn-danger">Delete</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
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