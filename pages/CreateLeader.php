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

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $first_name = $_POST['first_name'];
    $last_name = $_POST['last_name'];
    $contact_number = $_POST['contact_number'];
    $email = $_POST['email'];
    $date_of_joined = $_POST['date_of_joined'];
    $scout_possition_id = $_POST['scout_possition_id'];
    $group_id = $_POST['group_id'];
    $warrant_number = $_POST['warrant_number']; // Added field
    $created_by = $user_id;
    $created_on = date('Y-m-d');

    // Adjust the SQL query to include the warrant_number
    $sql = "INSERT INTO scout_leaders (first_name, last_name, contact_number, email, date_of_joined, scout_possition_id, group_id, warrant_number, created_by, created_on) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        // Adjust bind_param to match the SQL placeholders
        $stmt->bind_param("sssssiisis", $first_name, $last_name, $contact_number, $email, $date_of_joined, $scout_possition_id, $group_id, $warrant_number, $created_by, $created_on);
        $stmt->execute();
        $stmt->close();
        header('Location: Leaders.php');
        exit();
    } else {
        echo "Error preparing statement: " . $conn->error;
    }
}

// Fetch scout positions and groups for the dropdowns
$positionsSql = "SELECT * FROM scout_possition";
$positionsResult = $conn->query($positionsSql);

$groupsSql = "SELECT * FROM scout_groups";
$groupsResult = $conn->query($groupsSql);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="../css/css/bootstrap.min.css">
    <style>
        .form-container {
            max-width: 800px;
            margin: 0 auto;
        }

        .main-content {
            padding-bottom: 50px;
            /* Adjust to ensure space for the footer */
        }
    </style>
    <title>Create Leader</title>
</head>

<body>

    <?php include '../components/HeaderNav.php'; ?>
    <div class="container main-content mt-5">
        <div class="form-container bg-white rounded p-4 shadow-sm">
            <h2>Create New Leader</h2>
            <form method="post">
                <div class="form-group">
                    <label for="first_name">First Name</label>
                    <input type="text" name="first_name" id="first_name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label for="last_name">Last Name</label>
                    <input type="text" name="last_name" id="last_name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label for="contact_number">Contact Number</label>
                    <input type="text" name="contact_number" id="contact_number" class="form-control" required>
                </div>
                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" name="email" id="email" class="form-control" required>
                </div>
                <div class="form-group">
                    <label for="date_of_joined">Date of Joined</label>
                    <input type="date" name="date_of_joined" id="date_of_joined" class="form-control" required>
                </div>
                <div class="form-group">
                    <label for="scout_possition_id">Position</label>
                    <select name="scout_possition_id" id="scout_possition_id" class="form-control" required>
                        <option value="">Select Position</option>
                        <?php while ($position = $positionsResult->fetch_assoc()): ?>
                            <option value="<?php echo htmlspecialchars($position['possition_id']); ?>">
                                <?php echo htmlspecialchars($position['possition_name']); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="group_id">Group</label>
                    <select name="group_id" id="group_id" class="form-control" required>
                        <option value="">Select Group</option>
                        <?php while ($group = $groupsResult->fetch_assoc()): ?>
                            <option value="<?php echo htmlspecialchars($group['group_id']); ?>">
                                <?php echo htmlspecialchars($group['group_name']); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="warrant_number">Warrant Number</label>
                    <input type="text" name="warrant_number" id="warrant_number" class="form-control" required>
                </div>
                <button type="submit" class="btn btn-primary">Create Leader</button>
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