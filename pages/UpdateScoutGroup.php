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
$group_name = "";
$location = "";

if (isset($_GET['group_id'])) {
    $group_id = $_GET['group_id'];

    // Fetch existing data
    $sql = "SELECT group_name, location FROM scout_groups WHERE group_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $group_id);
    $stmt->execute();
    $stmt->bind_result($group_name, $location);

    if ($stmt->fetch()) {
        // Data fetched into variables
    } else {
        echo "Scout group not found";
        exit();
    }
    $stmt->close();
}

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $group_name = $_POST['group_name'];
    $location = $_POST['location'];

    // Validation
    if (empty($group_name)) {
        $errors['group_name'] = "Group name is required";
    }
    if (empty($location)) {
        $errors['location'] = "Location is required";
    }

    // If no errors, update the database
    if (empty($errors)) {
        $sql = "UPDATE scout_groups SET group_name = ?, location = ? WHERE group_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssi", $group_name, $location, $group_id);

        if ($stmt->execute()) {
            header("Location: ScoutGroup.php");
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
    <title>Update Scout Group</title>
</head>

<body>
    <?php include '../components/HeaderNav.php'; ?>
    <div class="d-flex vh-100 bg-light justify-content-center align-items-center">
        <div class="container">
            <h2>Update Scout Group</h2>
            <form method="post">
                <div class="mb-2">
                    <label>Group Name</label>
                    <input type="text" name="group_name" placeholder="Enter Group Name" class="form-control"
                        value="<?php echo htmlspecialchars($group_name); ?>" />
                    <?php if (isset($errors['group_name'])): ?>
                        <small class="text-danger"><?php echo $errors['group_name']; ?></small>
                    <?php endif; ?>
                </div>
                <div class="mb-2">
                    <label>Location</label>
                    <input type="text" name="location" placeholder="Enter Location" class="form-control"
                        value="<?php echo htmlspecialchars($location); ?>" />
                    <?php if (isset($errors['location'])): ?>
                        <small class="text-danger"><?php echo $errors['location']; ?></small>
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
