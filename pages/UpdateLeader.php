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
if (!$stmt) {
    die("Error preparing statement: " . $conn->error);
}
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
    $leader_id = $_POST['leader_id'];
    $first_name = $_POST['first_name'];
    $last_name = $_POST['last_name'];
    $contact_number = $_POST['contact_number'];
    $email = $_POST['email'];
    $date_of_joined = $_POST['date_of_joined'];
    $scout_possition_id = $_POST['scout_possition_id'];
    $group_id = $_POST['group_id'];
    $warrant_number = $_POST['warrant_number'];

    // Prepare the SQL update statement
    $sql = "UPDATE scout_leaders SET first_name = ?, last_name = ?, contact_number = ?, email = ?, date_of_joined = ?, scout_possition_id = ?, group_id = ?, warrant_number = ? WHERE leader_id = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        die("Error preparing statement: " . $conn->error);
    }

    // Bind the parameters
    $stmt->bind_param("sssssiisi", $first_name, $last_name, $contact_number, $email, $date_of_joined, $scout_possition_id, $group_id, $warrant_number, $leader_id);

    // Execute the statement
    $stmt->execute();

    // Check if any rows were affected
    if ($stmt->affected_rows > 0) {
        echo "Leader updated successfully.";
    } else {
        echo "No changes made or leader not found.";
    }

    // Close the statement
    $stmt->close();

    // Redirect to Leaders.php
    header('Location: Leaders.php');
    exit();
}

// Fetch scout positions and groups for the dropdowns
$positionsSql = "SELECT * FROM scout_possition";
$positionsResult = $conn->query($positionsSql);
if (!$positionsResult) {
    die("Error fetching scout positions: " . $conn->error);
}

$groupsSql = "SELECT * FROM scout_groups";
$groupsResult = $conn->query($groupsSql);
if (!$groupsResult) {
    die("Error fetching scout groups: " . $conn->error);
}

// Fetch leader details for the form
$leader_id = $_GET['leader_id'] ?? null;
$leader = [];
if ($leader_id) {
    $sql = "SELECT leader_id, first_name, last_name, contact_number, email, date_of_joined, scout_possition_id, group_id, warrant_number FROM scout_leaders WHERE leader_id = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        die("Error preparing statement: " . $conn->error);
    }
    $stmt->bind_param("i", $leader_id);
    $stmt->execute();
    $stmt->bind_result($id, $first_name, $last_name, $contact_number, $email, $date_of_joined, $scout_possition_id, $group_id, $warrant_number);

    if ($stmt->fetch()) {
        $leader = [
            'leader_id' => $id,
            'first_name' => $first_name,
            'last_name' => $last_name,
            'contact_number' => $contact_number,
            'email' => $email,
            'date_of_joined' => $date_of_joined,
            'scout_possition_id' => $scout_possition_id,
            'group_id' => $group_id,
            'warrant_number' => $warrant_number
        ];
    } else {
        echo "Leader not found.";
        exit();
    }
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="../css/css/bootstrap.min.css">
    <title>Update Leader</title>
</head>

<body>
    <?php include '../components/HeaderNav.php'; ?>
    <div class="d-flex vh-100 bg-light justify-content-center align-items-center">
        <div class="container">
            <h2>Update Leader</h2>
            <form method="post">
                <input type="hidden" name="leader_id" value="<?php echo htmlspecialchars($leader['leader_id'] ?? ''); ?>">
                <div class="form-group">
                    <label for="first_name">First Name</label>
                    <input type="text" name="first_name" id="first_name" class="form-control"
                        value="<?php echo htmlspecialchars($leader['first_name'] ?? ''); ?>" required>
                </div>
                <div class="form-group">
                    <label for="last_name">Last Name</label>
                    <input type="text" name="last_name" id="last_name" class="form-control"
                        value="<?php echo htmlspecialchars($leader['last_name'] ?? ''); ?>" required>
                </div>
                <div class="form-group">
                    <label for="contact_number">Contact Number</label>
                    <input type="text" name="contact_number" id="contact_number" class="form-control"
                        value="<?php echo htmlspecialchars($leader['contact_number'] ?? ''); ?>" required>
                </div>
                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" name="email" id="email" class="form-control"
                        value="<?php echo htmlspecialchars($leader['email'] ?? ''); ?>" required>
                </div>
                <div class="form-group">
                    <label for="date_of_joined">Date of Joined</label>
                    <input type="date" name="date_of_joined" id="date_of_joined" class="form-control"
                        value="<?php echo htmlspecialchars($leader['date_of_joined'] ?? ''); ?>" required>
                </div>
                <div class="form-group">
                    <label for="scout_possition_id">Position</label>
                    <select name="scout_possition_id" id="scout_possition_id" class="form-control" required>
                        <?php while ($row = $positionsResult->fetch_assoc()): ?>
                                <option value="<?php echo htmlspecialchars($row['possition_id']); ?>"
                                    <?php if (isset($leader['scout_possition_id']) && $leader['scout_possition_id'] == $row['possition_id'])
                                        echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($row['possition_name']); ?>
                                </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="group_id">Group</label>
                    <select name="group_id" id="group_id" class="form-control" required>
                        <?php while ($row = $groupsResult->fetch_assoc()): ?>
                                <option value="<?php echo htmlspecialchars($row['group_id']); ?>"
                                    <?php if (isset($leader['group_id']) && $leader['group_id'] == $row['group_id'])
                                        echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($row['group_name']); ?>
                                </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="warrant_number">Warrant Number</label>
                    <input type="text" name="warrant_number" id="warrant_number" class="form-control"
                        value="<?php echo htmlspecialchars($leader['warrant_number'] ?? ''); ?>" required>
                </div>
                <button type="submit" class="btn btn-primary">Update Leader</button>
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
