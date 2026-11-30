<?php
// Start the session
session_start();

include '../config.php'; // Database connection

// Check if the user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: /pages/Login.php');
    exit();
}

// Fetch the user role from session
$user_role = $_SESSION['user_role'];

// Check if the user is an admin
$isAdmin = ($user_role === 'admin');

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

// $leadersPerPage = 10;
// $currentPage = isset($_GET['page']) ? (int) $_GET['page'] : 1;
// $offset = ($currentPage - 1) * $leadersPerPage;

// // Search functionality
// $searchQuery = '';
// if (isset($_GET['search'])) {
//     $searchQuery = '%' . $_GET['search'] . '%';
// } else {
//     $searchQuery = '%'; // Show all if no search
// }

// Delete leader
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_leader_id'])) {
    $delete_leader_id = $_POST['delete_leader_id'];
    $sql = "DELETE FROM scout_leaders WHERE leader_id = ?";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("i", $delete_leader_id);
        $stmt->execute();
        $stmt->close();
        // Optionally, add a success message or redirect after deletion
    } else {
        echo "Error preparing statement: " . $conn->error;
    }
}


// Fetch leaders with search and pagination
$sql = "SELECT l.leader_id, l.first_name, l.last_name, l.contact_number, l.email, l.date_of_joined, l.warrant_number,
               p.possition_name, g.group_name 
        FROM scout_leaders l
        JOIN scout_possition p ON l.scout_possition_id = p.possition_id
        JOIN scout_groups g ON l.group_id = g.group_id
        WHERE l.first_name LIKE ? OR l.last_name LIKE ? OR l.email LIKE ? OR l.warrant_number LIKE ?";
$searchParam = "%" . $searchQuery . "%";
$stmt = $conn->prepare($sql);
if ($stmt) {
    // Bind parameters, including pagination limits
    $stmt->bind_param("ssss", $searchParam, $searchParam, $searchParam, $searchParam);
    $stmt->execute();

    $stmt->bind_result($leader_id, $first_name, $last_name, $contact_number, $email, $date_of_joined, $warrant_number, $possition_name, $group_name);
    $leaders = [];
    while ($stmt->fetch()) {
        $leaders[] = [
            'leader_id' => $leader_id,
            'first_name' => $first_name,
            'last_name' => $last_name,
            'contact_number' => $contact_number,
            'email' => $email,
            'date_of_joined' => $date_of_joined,
            'warrant_number' => $warrant_number,
            'possition_name' => $possition_name,
            'group_name' => $group_name
        ];
    }
    $stmt->close();
} else {
    die("Error preparing statement: " . $conn->error);
}

// Fetch total number of leaders for pagination
$sql = "SELECT COUNT(*) 
        FROM scout_leaders l
        JOIN scout_possition p ON l.scout_possition_id = p.possition_id
        JOIN scout_groups g ON l.group_id = g.group_id
        WHERE l.first_name LIKE ? OR l.last_name LIKE ? OR l.email LIKE ? OR l.warrant_number LIKE ?";
$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("ssss", $searchParam, $searchParam, $searchParam, $searchParam);
    $stmt->execute();
    $stmt->bind_result($totalLeaders);
    $stmt->fetch();
    $stmt->close();
    $totalPages = ceil($totalLeaders / $leadersPerPage);
} else {
    die("Error preparing statement: " . $conn->error);
}


// // Fetch total leaders
// $totalSql = "SELECT COUNT(*) as total 
//              FROM scout_leaders l
//              JOIN scout_groups g ON l.group_id = g.group_id
//              JOIN scout_possition p ON l.scout_possition_id = p.possition_id
//              WHERE l.first_name LIKE ? OR l.last_name LIKE ? OR l.email LIKE ? OR l.warrant_number LIKE ? OR p.possition_name LIKE ?";
// $totalStmt = $conn->prepare($totalSql);
// $totalStmt->bind_param("sssss", $searchQuery, $searchQuery, $searchQuery, $searchQuery, $searchQuery);
// $totalStmt->execute();

// // Fetch the total number of leaders manually
// $totalStmt->bind_result($totalLeaders);
// $totalStmt->fetch();
// $totalStmt->close();

// $totalPages = ceil($totalLeaders / $leadersPerPage);

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../css/tableButtons.css">
    <link rel="stylesheet" href="../css/css/bootstrap.min.css">
     <link rel="stylesheet" href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.2.2/css/buttons.dataTables.min.css">
    <title>Scout Leaders</title>
</head>

<body>
    <?php include '../components/HeaderNav.php'; ?>
    <div class="d-flex vh-100 bg-light justify-content-center align-items-center">
        <div class="container">
            <h2>Scout Leaders</h2>
            <a href="CreateLeader.php" class="btn btn-success mb-3">Add +</a>
            
            <div class="table-responsive">
                <table id="leadersTable" class="table .table-striped mt-3 table-hover">
                    <thead class="table-success .table-striped">
                        <tr>
                            <th>First Name</th>
                            <th>Last Name</th>
                            <th>Contact Number</th>
                            <th>Email</th>
                            <th>Date of Joined</th>
                            <th>Position</th>
                            <th>Group</th>
                            <th>Warrant Number</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($leaders as $row): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($row['first_name']); ?></td>
                                <td><?php echo htmlspecialchars($row['last_name']); ?></td>
                                <td><?php echo htmlspecialchars($row['contact_number']); ?></td>
                                <td><?php echo htmlspecialchars($row['email']); ?></td>
                                <td><?php echo htmlspecialchars($row['date_of_joined']); ?></td>
                                <td><?php echo htmlspecialchars($row['possition_name']); ?></td>
                                <td><?php echo htmlspecialchars($row['group_name']); ?></td>
                                <td><?php echo htmlspecialchars($row['warrant_number']); ?></td>
                                <td>
                                    <div class="d-flex">
                                        <a href="UpdateLeader.php?leader_id=<?php echo htmlspecialchars($row['leader_id']); ?>" class="btn btn-success btn-sm">Edit</a>
                                        <?php if ($isAdmin): ?>
                                        <button type="button" class="btn btn-danger btn-sm ml-2" data-bs-toggle="modal" data-bs-target="#deleteConfirmationModal" data-leader-id="<?php echo htmlspecialchars($row['leader_id']); ?>">
                                            Delete
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <thead class="table-success">
                        <tr>
                            <th>First Name</th>
                            <th>Last Name</th>
                            <th>Contact Number</th>
                            <th>Email</th>
                            <th>Date of Joined</th>
                            <th>Position</th>
                            <th>Group</th>
                            <th>Warrant Number</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                </table>
            </div>
           <!-- Delete Confirmation Modal -->
            <div class="modal fade" id="deleteConfirmationModal" tabindex="-1" aria-labelledby="deleteConfirmationModalLabel" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="deleteConfirmationModalLabel">Confirm Deletion</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            Are you sure you want to delete this leader?
                        </div>
                        <div class="modal-footer">
                            <form method="post" id="deleteLeaderForm">
                                <input type="hidden" name="delete_leader_id" id="delete_leader_id">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-danger">Delete</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php include '../components/Footer.php'; ?>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.11.5/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.2.2/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.2.2/js/buttons.print.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.2.2/js/buttons.html5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.1.3/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.53/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.53/vfs_fonts.js"></script>


    <script>
    $(document).ready(function () {
        $('#leadersTable').DataTable({
            dom: 'Blfrtip',
           
            lengthMenu: [
                [5, 10, 25, 50, 75, 100, -1],
                ['5', '10', '25', '50', '75', '100', 'All']
            ],
            pageLength: 10,
            language: {
                paginate: {
                    previous: '&laquo; Previous',
                    next: 'Next &raquo;'
                }
            },
             buttons: [
                {
                    extend: 'csvHtml5',
                    text: 'Export CSV',
                    className: 'btn btn-custom'
                },
                {
                    extend: 'excelHtml5',
                    text: 'Export Excel',
                    className: 'btn btn-custom'
                },
                {
                    extend: 'print',
                    text: 'Print',
                    className: 'btn btn-custom',
                    exportOptions: {
                        modifier: {
                            page: 'current' // Print only the current page
                        },
                        columns: ':not(:last-child)' // Exclude the last column (Action)
                    },
                    customize: function (win) {
                        // Get the username from PHP session variable
                        const username = '<?php echo htmlspecialchars($_SESSION["username"]); ?>';
                        
                        // Format the date to dd/mm/yyyy
                        const formattedDate = new Date().toLocaleDateString('en-GB', {
                            day: '2-digit',
                            month: '2-digit',
                            year: 'numeric'
                        });

                        // Styling and custom header
                        $(win.document.body)
                            .css('font-size', '10pt')
                            .css('color', 'black')
                            .prepend(
                                `<div style="width: 100%; display: flex; justify-content: space-between; color:black;">
                                    <p>Print Date: ${formattedDate}</p>
                                    <p>Printed by: ${username}</p>
                                </div>
                                <div style="display: flex; flex-direction: column; align-items: center; margin-bottom: 5px;">
                                    <img src="../img/KalutaraScouts.org.loogo.Color.png" style="height: 40px; margin-bottom: 5px;" />
                                    <h6 style="color: black;">Kalutara District Scout Association</h6>
                                </div>
                                <h6 style="text-align: left;">Scout Leaders Details</h6><hr>`
                            );

                        // Remove any existing titles or headers in the print view
                        $(win.document.body).find('title, h1, h2, .dataTables_wrapper .dataTables_paginate').remove();

                        // Add footer with number of records
                        $(win.document.body).append(
                            `<div style="align:left">Number of Records: ${$(win.document.body).find('table tbody tr').length}</div>`
                        );

                        // Add page numbers and footer
                        var rowsPerPage = 25; // Assuming 30 rows per page
                        var pages = Math.ceil($(win.document.body).find('table tbody tr').length / rowsPerPage);

                        $(win.document.head).append(`
                            <style>
                                @media print {
                                    @page {
                                        margin-top: 10mm; 
                                         margin-bottom: 25mm; 
                                         margin-left: 10mm; 
                                         margin-right: 10mm; 
                                    }
                                    body::after {
                                        content: "";
                                        counter-increment: page;
                                        position: fixed;
                                        bottom: 0;
                                        width: 100%;
                                        text-align: right;
                                        font-size: 10pt;
                                        display: flex;
                                        justify-content: space-between;
                                        padding: 0 10mm;
                                     }
                                    .footer-content {
                                        display: flex;
                                        justify-content: space-between;
                                        width: 100%;
                                        padding: 0 10mm;
                                        position: fixed;
                                        bottom: 0;
                                        font-size: 10pt;
                                    }
                                    .footer-line {
                                        margin-top: 10mm;                    
                                    
                                    }
                                    .footer-copy{
                                       margin-top: 10mm;
                                    }
                                }
                            </style>
                        `);

                        for (var i = 0; i < pages; i++) {
                            $(win.document.body).append(`
                            <div class="footer-line">
                                <hr class="footer-content footer-line">
                                <div class="footer-content footer-copy">
                                    <div>&copy; 2024 kalutarascouts.lk</div>
                                </div>
                                 </div>
                            `);
                        }

                        // Apply compact table style
                        $(win.document.body).find('table')
                            .addClass('compact')
                            .css('font-size', 'inherit');
                    }
                }
            ]
        });
        
          // Add custom styles to length selection dropdown
        $('.dataTables_length select').addClass('dataTables_wrapper dataTables_length');

        // Set scout ID in the modal
        $('#deleteConfirmationModal').on('show.bs.modal', function (event) {
            var button = $(event.relatedTarget);
            var scoutId = button.data('scout-id');
            $('#deleteScoutId').val(scoutId);
        });
    });
</script>


</body>

</html>
