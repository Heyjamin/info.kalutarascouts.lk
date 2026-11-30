<?php
// Start the session
session_start();

// Include necessary files

include '../config.php';

// Check if the user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: /pages/unauthorized.php');
    exit();
}

// Initialize variables
$groupRegNumber = $groupName = $location = "";
$regNumberErr = $groupNameErr = $locationErr = "";
$successMessage = $errorMessage = "";

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Validate group registration number
    if (empty($_POST["group_reg_number"])) {
        $regNumberErr = "Group Registration Number is required";
    } else {
        $groupRegNumber = $_POST["group_reg_number"];
    }

    // Validate group name
    if (empty($_POST["group_name"])) {
        $groupNameErr = "Group Name is required";
    } else {
        $groupName = $_POST["group_name"];
    }

    // Validate location
    if (empty($_POST["location"])) {
        $locationErr = "Location is required";
    } else {
        $location = $_POST["location"];
    }

    // If no errors, proceed to insert into database
    if (empty($regNumberErr) && empty($groupNameErr) && empty($locationErr)) {
        $sql = "INSERT INTO scout_groups (group_reg_number, group_name, location) VALUES (?, ?, ?)";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("sss", $groupRegNumber, $groupName, $location);
            if ($stmt->execute()) {
                $successMessage = "Scout group created successfully!";
                // Clear form fields
                $groupRegNumber = $groupName = $location = "";
            } else {
                $errorMessage = "Error: " . $stmt->error;
            }
            $stmt->close();
        } else {
            $errorMessage = "Error preparing statement: " . $conn->error;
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
    <title>Create Scout Group</title>
</head>

<body>
    <?php include '../components/HeaderNav.php'; ?>
    <div class="container mt-5">
        <h2>Create Scout Group</h2>
        <?php if ($successMessage): ?>
            <div class="alert alert-success"><?php echo $successMessage; ?></div>
        <?php endif; ?>
        <?php if ($errorMessage): ?>
            <div class="alert alert-danger"><?php echo $errorMessage; ?></div>
        <?php endif; ?>
        <form method="post" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>">
            <div class="mb-3">
                <label for="group_reg_number" class="form-label">Group Registration Number</label>
                <input type="text" class="form-control" id="group_reg_number" name="group_reg_number"
                    value="<?php echo htmlspecialchars($groupRegNumber); ?>">
                <div class="text-danger"><?php echo $regNumberErr; ?></div>
            </div>
            <div class="mb-3">
                <label for="group_name" class="form-label">Group Name</label>
                <input type="text" class="form-control" id="group_name" name="group_name"
                    value="<?php echo htmlspecialchars($groupName); ?>">
                <div class="text-danger"><?php echo $groupNameErr; ?></div>
            </div>
            <div class="mb-3">
                <label for="location" class="form-label">Location</label>
                <input type="text" class="form-control" id="location" name="location"
                    value="<?php echo htmlspecialchars($location); ?>">
                <div class="text-danger"><?php echo $locationErr; ?></div>
            </div>
            <button type="submit" class="btn btn-success">Create</button>
        </form>
    </div>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="../css/js/bootstrap.bundle.min.js"></script>
</body>

</html>

<?php
// Close the connection
$conn->close();
?>