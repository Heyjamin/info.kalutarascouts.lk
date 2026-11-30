<?php
session_start();

include '../config.php'; // Database connection

// Check user session and role
if (!isset($_SESSION['user_id'])) {
    header('Location: /pages/Login.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$sql = "SELECT role FROM users WHERE user_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$stmt->bind_result($role);
$stmt->fetch();
$stmt->close();

// Redirect if the user is not an admin
if ($role !== 'admin') {
    header('Location: /pages/unauthorized.php');
    exit();
}

// Handle adding a new position
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['position_name'])) {
    $position_name = $_POST['position_name'];

    $sql = "INSERT INTO scout_possition (possition_name) VALUES (?)";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("s", $position_name);
        $stmt->execute();
        $stmt->close();
        // Redirect or display a success message
    } else {
        echo "Error preparing statement: " . $conn->error;
    }
}

// Handle searching positions
$search = isset($_GET['search']) ? $_GET['search'] : '';

// Fetch positions
$sql = "SELECT * FROM scout_possition WHERE possition_name LIKE ? ORDER BY possition_name";
$stmt = $conn->prepare($sql);
$searchTerm = '%' . $search . '%';
$stmt->bind_param("s", $searchTerm);
$stmt->execute();

// Bind results to variables
$stmt->bind_result($possition_id, $possition_name);

$positions = [];
while ($stmt->fetch()) {
    $positions[] = [
        'possition_id' => $possition_id,
        'possition_name' => $possition_name
    ];
}
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="../css/css/bootstrap.min.css">
    <title>Manage Positions</title>
</head>

<body>
    <?php include '../components/HeaderNav.php'; ?>

    <div class="container mt-4">
        <h2>Manage Positions</h2>

        <!-- Search Form -->
        <form method="get" class="mb-3">
            <div class="input-group">
                <input type="text" class="form-control" name="search" placeholder="Search positions"
                    value="<?php echo htmlspecialchars($search); ?>">
                <button class="btn btn-primary" type="submit">Search</button>
            </div>
        </form>

        <!-- Add Position Form -->
        <form method="post" class="mb-4">
            <div class="input-group">
                <input type="text" class="form-control" name="position_name" placeholder="New Position Name" required>
                <button class="btn btn-success" type="submit">Add Position</button>
            </div>
        </form>

        <!-- Display Positions -->
        <table class="table table-bordered">
            <thead>
                <tr>
                    <th>Position Name</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($positions as $position): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($position['possition_name']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="../css/js/bootstrap.bundle.min.js"></script>
</body>

</html>

<?php
// Close the connection
$conn->close();
?>
