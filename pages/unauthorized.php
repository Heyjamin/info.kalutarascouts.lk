<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="../css/css/bootstrap.min.css">
    <title>Unauthorized Access</title>
    <style>
        .container {
            max-width: 600px;
            margin: 50px auto;
            padding: 20px;
            background-color: white;
            border-radius: 8px;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
        }

        .container h2 {
            color: #dc3545;
        }
    </style>
</head>

<body>
    <?php
    // Include the header navigation
    include '../components/HeaderNav.php';
    ?>
    <div class="vh-100">
        <div class="container">
            <h2>Unauthorized Access</h2>
            <p>You do not have permission to access this page. Please contact your administrator if you believe this is
                a mistake.</p>
            <a href="/index.php" class="btn btn-primary">Return to Home</a>
        </div>
    </div>
    <?php include '../components/Footer.php'; ?>

    <script src="https://code.jquery.com/jquery-3.5.1.min.js"></script>
    <script src="../css/js/bootstrap.bundle.min.js"></script>
</body>

</html>