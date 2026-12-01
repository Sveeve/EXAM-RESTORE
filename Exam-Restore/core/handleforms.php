<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/dbConfig.php';
require_once __DIR__ . '/models.php';

requireLogin();

$user_id = currentUserId();

function saveBookingRequestImage($file)
{
    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The image could not be uploaded. Please try again.');
    }

    $maxBytes = 5 * 1024 * 1024;
    if ($file['size'] > $maxBytes || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Choose an image smaller than 5 MB.');
    }

    $imageInfo = getimagesize($file['tmp_name']);
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($file['tmp_name']);
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp'
    ];
    if ($imageInfo === false || !isset($extensions[$mimeType]) || $imageInfo['mime'] !== $mimeType) {
        throw new RuntimeException('Choose a valid JPEG, PNG, GIF, or WebP image.');
    }

    $uploadDirectory = dirname(__DIR__) . '/uploads/booking_requests';
    if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
        throw new RuntimeException('The image could not be saved. Please try again later.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mimeType];
    if (!move_uploaded_file($file['tmp_name'], $uploadDirectory . '/' . $filename)) {
        throw new RuntimeException('The image could not be saved. Please try again later.');
    }

    return 'uploads/booking_requests/' . $filename;
}

// -- Transactions --
function runInTransaction($pdo, $callback)
{
    $pdo->beginTransaction();

    try {
        $callback();
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        throw $e;
    }
}

// -- Passenger and booking actions --
if (isset($_POST['registerAndBookBtn'])) {
    requireAdmin();

    $passenger_id = insertPassenger(
        $pdo,
        $user_id,
        trim($_POST['first_name']),
        trim($_POST['last_name']),
        trim($_POST['email']),
        trim($_POST['phone'])
    );

    $customer = findUserByEmail($pdo, trim($_POST['email']));

    insertBooking(
        $pdo,
        $user_id,
        $passenger_id,
        $customer ? $customer['user_id'] : null,
        trim($_POST['flight_number']),
        trim($_POST['route_origin']),
        trim($_POST['route_destination']),
        trim($_POST['assigned_seat']),
        $_POST['ticket_price'],
        str_replace('T', ' ', $_POST['scheduled_departure'])
    );

    header('Location: ../index.php');
    exit();
}

// -- Passenger actions --
if (isset($_POST['insertPassengerBtn'])) {
    requireAdmin();

    insertPassenger(
        $pdo,
        $user_id,
        trim($_POST['first_name']),
        trim($_POST['last_name']),
        trim($_POST['email']),
        trim($_POST['phone'])
    );

    header('Location: ../index.php');
    exit();
}

if (isset($_POST['editPassengerBtn'])) {
    requireAdmin();

    updatePassenger(
        $pdo,
        $_GET['passenger_id'],
        $user_id,
        trim($_POST['first_name']),
        trim($_POST['last_name']),
        trim($_POST['email']),
        trim($_POST['phone'])
    );

    header('Location: ../index.php');
    exit();
}

if (isset($_POST['deletePassengerBtn'])) {
    requireAdmin();

    deletePassenger($pdo, $_GET['passenger_id'], $user_id);

    header('Location: ../index.php');
    exit();
}

// -- Booking actions --
if (isset($_POST['updateBookingBtn'])) {
    requireAdmin();

    updateBooking(
        $pdo,
        $_GET['booking_id'],
        $user_id,
        trim($_POST['flight_number']),
        trim($_POST['route_origin']),
        trim($_POST['route_destination']),
        trim($_POST['assigned_seat']),
        $_POST['ticket_price'],
        str_replace('T', ' ', $_POST['scheduled_departure'])
    );

    header('Location: ../index.php');
    exit();
}

if (isset($_POST['deleteBookingBtn'])) {
    requireAdmin();

    deleteBooking($pdo, $_GET['booking_id'], $user_id);

    header('Location: ../index.php');
    exit();
}

if (isset($_POST['restorePassengerBtn'])) {
    requireAdmin();

    if (!restorePassenger($pdo, (int) ($_POST['passenger_id'] ?? 0), $user_id)) {
        http_response_code(409);
        exit('The passenger could not be restored. It may already be active or no longer exist.');
    }

    header('Location: ../auditlog.php');
    exit();
}

if (isset($_POST['restoreBookingBtn'])) {
    requireAdmin();

    if (!restoreBooking($pdo, (int) ($_POST['booking_id'] ?? 0), $user_id)) {
        http_response_code(409);
        exit('The booking could not be restored. It may already be active or its passenger is unavailable.');
    }

    header('Location: ../auditlog.php');
    exit();
}

// -- Customer requests --
if (isset($_POST['requestRescheduleBtn'])) {
    requireCustomer();

    $booking_id = $_POST['booking_id'];
    $date = $_POST['requested_departure'];
    $reason = trim($_POST['reason']);

    if (!customerOwnsBooking($pdo, $booking_id, $user_id)) {
        exit('Ticket not found.');
    }

    createRescheduleRequest($pdo, $booking_id, $user_id, str_replace('T', ' ', $date), $reason);

    header('Location: ../reschedule.php');
    exit();
}

if (isset($_POST['submitBookingRequestBtn'])) {
    requireCustomer();

    $request_id = $_POST['request_id'] ?? 0;
    try {
        $issue_image_path = saveBookingRequestImage($_FILES['issue_image'] ?? null);
    } catch (RuntimeException $e) {
        $_SESSION['booking_request_form'] = $_POST;
        $_SESSION['booking_request_error'] = $e->getMessage();
        header('Location: ../booking_request.php');
        exit();
    }

    $first_name = trim($_POST['passenger_first_name']);
    $last_name = trim($_POST['passenger_last_name']);
    $email = trim($_POST['passenger_email']);
    $phone = trim($_POST['passenger_phone']);
    $flight = trim($_POST['flight_number']);
    $origin = trim($_POST['route_origin']);
    $destination = trim($_POST['route_destination']);
    $date = str_replace('T', ' ', $_POST['requested_departure']);

    if ($request_id > 0) {
        updateBookingRequest(
            $pdo, $request_id, $user_id,
            $first_name, $last_name, $email, $phone,
            $flight, $origin, $destination, $date, $issue_image_path
        );
    } else {
        createBookingRequest(
            $pdo, $user_id,
            $first_name, $last_name, $email, $phone,
            $flight, $origin, $destination, $date, $issue_image_path
        );
    }

    header('Location: ../booking_request.php');
    exit();
}

// -- Admin review actions --
if (isset($_POST['approveBookingRequestBtn']) ||
    isset($_POST['rejectBookingRequestBtn']) ||
    isset($_POST['returnBookingRequestBtn'])) {

    requireAdmin();

    if (isset($_POST['approveBookingRequestBtn'])) {
        $decision = 'approved';
    } elseif (isset($_POST['returnBookingRequestBtn'])) {
        $decision = 'needs_changes';
    } else {
        $decision = 'rejected';
    }

    reviewBookingRequest(
        $pdo,
        $_POST['request_id'],
        $user_id,
        $decision,
        trim($_POST['admin_response'] ?? ''),
        $_POST['assigned_seat'] ?? null,
        $_POST['ticket_price'] ?? null
    );

    header('Location: ../admin_booking_requests.php');
    exit();
}

if (isset($_POST['approveRescheduleBtn']) || isset($_POST['rejectRescheduleBtn'])) {
    requireAdmin();

    $decision = isset($_POST['approveRescheduleBtn']) ? 'approved' : 'rejected';

    reviewRescheduleRequest(
        $pdo,
        $_POST['request_id'],
        $user_id,
        $decision,
        trim($_POST['admin_response'] ?? '')
    );

    header('Location: ../admin_requests.php');
    exit();
}

echo "Invalid form submission.";
?>
