<?php
// Start the session
session_start();

// Check if the user is logged in
if (!isset($_SESSION['user_id'])) {
    // User is not logged in, redirect to the login page
    header('Location: /pages/Login.php');
    exit();
}

// Include database configuration
include '../config.php';

// Fetch the user role from session
$user_role = $_SESSION['user_role'];

// Check if the user is an admin
$isAdmin = ($user_role === 'admin');

// // Initialize pagination
// $scoutsPerPage = 10;
// $currentPage = isset($_GET['page']) ? (int)$_GET['page'] : 1;
// $offset = ($currentPage - 1)*$scoutsPerPage;

// Initialize search query
// $searchQuery = "";
// if (isset($_GET['search'])) {
//     $searchQuery = $_GET['search'];
// }

// Delete scout
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_scout_id']) && $isAdmin) {
    $scout_id = $_POST['delete_scout_id'];
    $sql = "DELETE FROM scouts WHERE scout_id = ?";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("i", $scout_id);
        $stmt->execute();
        $stmt->close();
    } else {
        echo "Error preparing statement: " . $conn->error;
    }
}


// Fetch scouts with search and pagination
$sql = "SELECT s.scout_id, s.scout_register_number, s.first_name, s.last_name, s.date_of_birth, s.gender, s.contact_number, s.email, g.group_id, g.group_name 
        FROM scouts s 
        LEFT JOIN scout_groups g ON s.group_id = g.group_id 
        WHERE s.scout_register_number LIKE ? OR s.first_name LIKE ? OR s.last_name LIKE ? OR g.group_name LIKE ?";
$searchParam = "%" . $searchQuery . "%";
$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("ssss", $searchParam, $searchParam, $searchParam, $searchParam);
    $stmt->execute();

    $stmt->bind_result($scout_id, $scout_register_number, $first_name, $last_name, $date_of_birth, $gender, $contact_number, $email, $group_id, $group_name);
    $scouts = [];
    while ($stmt->fetch()) {
        $scouts[] = [
            'scout_id' => $scout_id,
            'scout_register_number' => $scout_register_number,
            'first_name' => $first_name,
            'last_name' => $last_name,
            'date_of_birth' => $date_of_birth,
            'gender' => $gender,
            'contact_number' => $contact_number,
            'email' => $email,
            'group_id' => $group_id,
            'group_name' => $group_name
        ];
    }
    $stmt->close();
} else {
    die("Error preparing statement: " . $conn->error);
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
   <link rel="stylesheet" href="../css/tableButtons.css">
    <link rel="stylesheet" href="../css/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/5.3.0/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/2.1.3/css/dataTables.bootstrap5.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/buttons/3.1.1/css/buttons.dataTables.css">

    <title>Scout Records</title>
</head>

<body>
    <?php
    // Include the header navigation
    include '../components/HeaderNav.php';
    ?>
    <div class="container my-5">
        <h2>Scout Records</h2>
        <a href="CreateScout.php" class="btn btn-success mb-3">Add +</a>
       
        <div class="table-responsive">
            <table id="scoutsTable" class="table table-striped">
                <thead class="table-success">
                    <tr>
                        <th>Register Number</th>
                        <th>First Name</th>
                        <th>Last Name</th>
                        <th>Date of Birth</th>
                        <th>Gender</th>
                        <th>Contact Number</th>
                        <th>Email</th>
                        <th>Group</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($scouts as $row): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['scout_register_number']); ?></td>
                            <td><?php echo htmlspecialchars($row['first_name']); ?></td>
                            <td><?php echo htmlspecialchars($row['last_name']); ?></td>
                            <td><?php echo date("d-m-Y", strtotime($row['date_of_birth'])); ?></td>
                            <td><?php echo htmlspecialchars($row['gender']); ?></td>
                            <td><?php echo htmlspecialchars($row['contact_number']); ?></td>
                            <td><?php echo htmlspecialchars($row['email']); ?></td>
                            <td><?php echo htmlspecialchars($row['group_name']); ?></td>
                            <td>
                                <div class="d-flex">
                                    <a href="UpdateScout.php?scout_id=<?php echo htmlspecialchars($row['scout_id']); ?>" class="btn btn-success btn-sm">Edit</a>
                                    <?php if ($isAdmin): ?>
                                        <button type="button" class="btn btn-danger btn-sm ml-2" data-bs-toggle="modal" data-bs-target="#deleteConfirmationModal" data-scout-id="<?php echo htmlspecialchars($row['scout_id']); ?>">
                                            Delete
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                       <?php endforeach; ?>
                    
                </tbody>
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
                    Are you sure you want to delete this scout?
                </div>
                <div class="modal-footer">
                    <form method="post" class="d-inline">
                        <input type="hidden" name="delete_scout_id" id="deleteScoutId">
                        <button type="submit" class="btn btn-danger">Delete</button>
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
<script src="https://code.jquery.com/jquery-3.7.1.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/2.1.3/js/dataTables.js"></script>
<script src="https://cdn.datatables.net/2.1.3/js/dataTables.bootstrap5.js"></script>
<script src="https://cdn.datatables.net/buttons/3.1.1/js/dataTables.buttons.js"></script>
<script src="https://cdn.datatables.net/buttons/3.1.1/js/buttons.dataTables.js"></script>
<script src="https://cdn.datatables.net/buttons/3.1.1/js/buttons.print.min.js"></script>
<script src="https://cdn.datatables.net/buttons/3.1.1/js/buttons.colVis.min.js"></script>
<script src="https://cdn.datatables.net/select/2.0.4/js/dataTables.select.js"></script>
<script src="https://cdn.datatables.net/select/2.0.4/js/select.dataTables.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>
<script src="https://cdn.datatables.net/buttons/3.1.1/js/buttons.html5.min.js"></script>
 <script>
new DataTable('#scoutsTable', {
    layout: {
        topStart:
          
         {
            pageLength: {
                menu: [ [10, 25, 50, 100,-1],
                ['10','25','50','100','All']]
            },
             buttons: [
                 'colvis',
                'excelHtml5', 
                'csvHtml5',
                
                {
                    extend: 'print',
                    text: 'Print all',
                    exportOptions: {
                        modifier: {
                            selected: null
                        }
                    }
                },
                {
                    extend: 'print',
                    text: 'Print selected',
                    exportOptions: {
                        columns: ':visible'
                    }
                    
                }
            ]
             
        },
        topEnd: {
            search: {
                placeholder: 'Type search here'
            }
        },
        bottomEnd: {
            paging: {
                buttons: 6
            }
        },
        columnDefs: [
        {
            targets: -1,
            visible: false
        }
    ]
    },
    select: true
});
</script>


</div>
<?php include '../components/Footer.php'; ?>

</body>

</html>
