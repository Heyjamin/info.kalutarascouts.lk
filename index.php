<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: pages/Login.php");
    exit();
}

// Check if user is a guest
if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'guest') {
    // Redirect guest users to a guest-specific page
    header("Location: pages/guest.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="css/styles.css">
    <link rel="stylesheet" href="css/css/bootstrap.min.css">
    <title>Kalutara District Scout Association</title>
    <link rel="icon" type="image/x-icon" href="/img/favicon/favicon.ico">
</head>

<body>
    <?php include 'components/HeaderNav.php'; ?>
    <div class="content-container d-flex vh-100 justify-content-center align-items-center">
        <div class="container">
            <div class="d-flex flex-column align-items-center">
                <center>
                    <img src="https://kalutarascouts.lk/wp-content/uploads/2024/07/cropped-KalutaraScouts.org_.loogo_.Color_.png"
                        alt="Bammer Logo" width="400" />
                    <h4>Kalutara District Scout Association</h4>
                    <p>Official data portal of Kalutara scouts</p>
                    <div class="d-flex justify-content-center align-items-center">
                        <a href="pages/UserProfile.php" class="btn btn-primary mt-3">View Profile</a>
                    </div>
                </center>
            </div>
        </div>
    </div>
    <?php include 'components/Footer.php'; ?>
    <script src="https://code.jquery.com/jquery-3.5.1.min.js"></script>
    <script src="css/js/bootstrap.bundle.min.js"></script>
</body>

</html>