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

$usersPerPage = 10;
$currentPage = isset($_GET['page']) ? (int) $_GET['page'] : 1;
$offset = ($currentPage - 1) * $usersPerPage;

// Search query
$search = '';
if (isset($_GET['search'])) {
    $search = $_GET['search'];
}

// Delete user
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_user_id'])) {
    $delete_user_id = $_POST['delete_user_id'];
    $sql = "DELETE FROM users WHERE user_id = ?";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("i", $delete_user_id);
        $stmt->execute();
        $stmt->close();
        // Optionally, add a success message or redirect after deletion
        header('Location: Users.php'); // Redirect to avoid resubmission on refresh
        exit();
    } else {
        echo "Error preparing statement: " . $conn->error;
    }
}

// Fetch users with search query
$sql = "SELECT u.user_id, u.username, u.first_name, u.last_name, u.email, u.contact_number, u.role, g.group_name 
        FROM users u 
        LEFT JOIN scout_groups g ON u.group_id = g.group_id 
        WHERE u.username LIKE ? 
           OR u.first_name LIKE ? 
           OR u.last_name LIKE ? 
           OR u.role LIKE ? 
           OR g.group_name LIKE ? 
        LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    die("Error preparing statement: " . $conn->error);
}
$searchTerm = "%$search%";
$stmt->bind_param("ssssssi", $searchTerm, $searchTerm, $searchTerm, $searchTerm, $searchTerm, $usersPerPage, $offset);
$stmt->execute();

// Bind the result variables
$stmt->bind_result($user_id, $username, $first_name, $last_name, $email, $contact_number, $role, $group_name);

$results = array();
while ($stmt->fetch()) {
    $results[] = array(
        'user_id' => $user_id,
        'username' => $username,
        'first_name' => $first_name,
        'last_name' => $last_name,
        'email' => $email,
        'contact_number' => $contact_number,
        'role' => $role,
        'group_name' => $group_name
    );
}
$stmt->close();

// Fetch total users with search query
$totalSql = "SELECT COUNT(*) as total 
             FROM users u 
             LEFT JOIN scout_groups g ON u.group_id = g.group_id 
             WHERE u.username LIKE ? 
                OR u.first_name LIKE ? 
                OR u.last_name LIKE ? 
                OR u.role LIKE ? 
                OR g.group_name LIKE ?";
$totalStmt = $conn->prepare($totalSql);
if (!$totalStmt) {
    die("Error preparing statement: " . $conn->error);
}
$totalStmt->bind_param("sssss", $searchTerm, $searchTerm, $searchTerm, $searchTerm, $searchTerm);
$totalStmt->execute();
$totalStmt->bind_result($totalUsers);
$totalStmt->fetch();
$totalStmt->close();

$totalPages = ceil($totalUsers / $usersPerPage);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="../css/css/bootstrap.min.css">
    <title>User Records</title>
</head>

<body>
    <?php include '../components/HeaderNav.php'; ?>
    <div class="d-flex vh-100 bg-light justify-content-center align-items-center">
        <div class="container">
            <h2>Users</h2>
            <a href="CreateUser.php" class="btn btn-success mb-3">Add +</a>

            <form method="get" class="mb-3">
                <input type="text" name="search" class="form-control"
                    placeholder="Search by username, name, role, or group"
                    value="<?php echo htmlspecialchars($search); ?>">
                <button type="submit" class="btn btn-primary mt-2">Search</button>
            </form>

            <table class="table table-bordered mt-3">
                <thead>
                    <tr>
                        <th>Username</th>
                        <th>First Name</th>
                        <th>Last Name</th>
                        <th>Email</th>
                        <th>Contact Number</th>
                        <th>Role</th>
                        <th>Group</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($results as $row): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['username']); ?></td>
                            <td><?php echo htmlspecialchars($row['first_name']); ?></td>
                            <td><?php echo htmlspecialchars($row['last_name']); ?></td>
                            <td><?php echo htmlspecialchars($row['email']); ?></td>
                            <td><?php echo htmlspecialchars($row['contact_number']); ?></td>
                            <td><?php echo htmlspecialchars($row['role']); ?></td>
                            <td><?php echo htmlspecialchars($row['group_name']); ?></td>
                            <td>
                                <div class="d-flex">
                                    <a href="UpdateUser.php?user_id=<?php echo htmlspecialchars($row['user_id']); ?>"
                                        class="btn btn-success">Edit</a>
                                    <form method="post"
                                        onsubmit="return confirm('Are you sure you want to delete this user?');"
                                        class="ml-2">
                                        <input type="hidden" name="delete_user_id"
                                            value="<?php echo htmlspecialchars($row['user_id']); ?>">
                                        <button type="submit" class="btn btn-danger">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <div class="d-flex justify-content-between mt-3">
                <a class="btn btn-secondary <?php if ($currentPage <= 1) echo 'disabled'; ?>"
                    href="?page=<?php echo max(1, $currentPage - 1); ?>&search=<?php echo htmlspecialchars($search); ?>">Previous</a>
                <span>Page <?php echo $currentPage; ?> of <?php echo $totalPages; ?></span>
                <a class="btn btn-secondary <?php if ($currentPage >= $totalPages) echo 'disabled'; ?>"
                    href="?page=<?php echo min($totalPages, $currentPage + 1); ?>&search=<?php echo htmlspecialchars($search); ?>">Next</a>
            </div>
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
