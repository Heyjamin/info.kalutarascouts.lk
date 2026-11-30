<?php
session_start();
include '../config.php';

$errors = [];
$username = "";
$password = "";

// Handle regular user login
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (isset($_POST['login'])) {
        $username = trim($_POST['username']); // Trim to remove extra spaces
        $password = $_POST['password'];

        if (empty($username)) {
            $errors['username'] = "Username is required";
        }

        if (empty($password)) {
            $errors['password'] = "Password is required";
        }

        if (empty($errors)) {
            $sql = "SELECT user_id, username, password, role FROM users WHERE username = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $stmt->bind_result($user_id, $db_username, $db_password, $role);
            
            if ($stmt->fetch() && password_verify($password, $db_password)) {
                // Start the session and set session variables
                $_SESSION['user_id'] = $user_id;
                $_SESSION['user_role'] = $role;
                $_SESSION['username'] = $username;

                // Redirect based on role
                if ($role === 'admin') {
                    header("Location: ../index.php"); // Admin dashboard or any other admin page
                } elseif ($role === 'guest') {
                    header("Location: ../index.php"); // Guest-specific page
                } else {
                    header("Location: ../index.php"); // Default page for other roles
                }
                exit();
            } else {
                $errors['login'] = "Invalid username or password";
            }
            
            $stmt->close();
        }
    } elseif (isset($_POST['guest_login'])) {
        // Handle guest login
        $_SESSION['user_id'] = 0; // 0 user ID for guest
        $_SESSION['user_role'] = 'guest'; // Set role as guest

        // Redirect to guest page
        header("Location: ../index.php");
        exit();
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
    <title>User Login</title>
</head>

<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-success">
        <div class="container-fluid">
            <a class="navbar-brand" href="/">Kalutara Scouts Data Portal</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav"
                aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav">
                    <li class="nav-item">
                        <a class="nav-link active" href="/pages/guest.php">Guest Page</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
    <div class="container d-flex vh-100 justify-content-center align-items-center">
        <div class="w-50 bg-light p-4 rounded">
            <h2>User Login</h2>
            <form method="post">
                <div class="mb-3">
                    <label for="username" class="form-label">Username</label>
                    <input type="text" class="form-control" id="username" name="username"
                        value="<?php echo htmlspecialchars($username); ?>">
                    <?php if (isset($errors['username'])): ?>
                        <div class="text-danger"><?php echo htmlspecialchars($errors['username']); ?></div>
                    <?php endif; ?>
                </div>
                <div class="mb-3">
                    <label for="password" class="form-label">Password</label>
                    <input type="password" class="form-control" id="password" name="password">
                    <?php if (isset($errors['password'])): ?>
                        <div class="text-danger"><?php echo htmlspecialchars($errors['password']); ?></div>
                    <?php endif; ?>
                </div>
                <?php if (isset($errors['login'])): ?>
                    <div class="text-danger"><?php echo htmlspecialchars($errors['login']); ?></div>
                <?php endif; ?>
                <div class="d-flex justify-content-start">
                    <button type="submit" name="login" class="btn btn-primary">Login</button>
                    <button type="submit" name="guest_login" class="btn btn-secondary ml-3">Login as Guest</button>
                </div>
            </form>
        </div>
    </div>
    <?php include '../components/Footer.php'; ?>
    <script src="https://code.jquery.com/jquery-3.5.1.min.js"></script>
    <script src="../css/js/bootstrap.bundle.min.js"></script>
</body>

</html>

<?php $conn->close(); ?>
