<?php
session_start();
require 'config/database.php';

/* =======================
   PHPMailer setup
======================= */
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/vendor/phpmailer/phpmailer/src/Exception.php';
require __DIR__ . '/vendor/phpmailer/phpmailer/src/PHPMailer.php';
require __DIR__ . '/vendor/phpmailer/phpmailer/src/SMTP.php';

use MongoDB\BSON\UTCDateTime;

/* =======================
   Auth check
======================= */
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_email = $_SESSION['user_email'] ?? 'unknown@user.com';

$billCollection = $db->bill;

/* =======================
   Load paid bills
======================= */
$paidBillsCursor = $billCollection->find(
    [
        'userId' => $user_id,
        'bill_status' => 'Paid',
        'bill_type' => ['$in' => ['income', 'road']]
    ],
    ['sort' => ['bill_createdAt' => -1]]
);
$paidBills = iterator_to_array($paidBillsCursor);

$errors = [];

/* =======================
   Handle form submit
======================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $bill_id = $_POST['bill_id'] ?? '';
    $reason = trim($_POST['reason'] ?? '');

    if ($bill_id === '') {
        $errors[] = 'Please select a bill.';
    }
    if ($reason === '') {
        $errors[] = 'Please provide a refund reason.';
    }
    if (!isset($_FILES['proof']) || $_FILES['proof']['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Please upload a proof file.';
    }

    $billDoc = null;
    if (empty($errors)) {
        $billDoc = $billCollection->findOne([
            'bill_id' => $bill_id,
            'userId' => $user_id,
            'bill_status' => 'Paid'
        ]);

        if (!$billDoc) {
            $errors[] = 'Invalid bill selected.';
        }
    }

    /* =======================
       Send email
    ======================= */
    if (empty($errors)) {

        $billType = strtoupper($billDoc['bill_type']);
        $amount = number_format((float) $billDoc['bill_amount'], 2);

        $mail = new PHPMailer(true);

        try {
            // SMTP config
            $mail->isSMTP();
            $mail->Host = 'smtp.gmail.com';
            $mail->SMTPAuth = true;
            $mail->Username = 'ongrz-wm22@student.tarc.edu.my';
            $mail->Password = 'usfyckmlgqopnrjx';
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = 587;

            // Email info
            $mail->setFrom('ongrz-wm22@student.tarc.edu.my', 'Tax Collector System');
            $mail->addAddress('ongrz-wm22@student.tarc.edu.my');

            // Attachment
            $mail->addAttachment(
                $_FILES['proof']['tmp_name'],
                $_FILES['proof']['name']
            );

            // Content
            $mail->isHTML(false);
            $mail->Subject = "[Refund Request] Bill ID: {$bill_id}";
            $mail->Body =
                "Refund Request Details\n" .
                "----------------------\n" .
                "User ID   : {$user_id}\n" .
                "User Email: {$user_email}\n\n" .
                "Bill ID   : {$bill_id}\n" .
                "Bill Type : {$billType}\n" .
                "Amount    : RM {$amount}\n\n" .
                "Reason:\n{$reason}\n";

            $mail->send();

            header('Location: refund.php?success=1');
            exit;

        } catch (Exception $e) {
            $errors[] = "Email failed: " . $mail->ErrorInfo;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Tax Collector - Request Refund</title>
    <link rel="stylesheet" href="styles.css">
</head>

<body>
    <div class="layout">
        <?php include 'sidebar.php'; ?>

        <main class="container">
            <section class="card">
                <h1 class="app-title">Tax Collector</h1>
                <h2 class="card-title">Request Refund (Email Submission)</h2>

                <?php foreach ($errors as $err): ?>
                    <div class="alert error"><?= htmlspecialchars($err) ?></div>
                <?php endforeach; ?>

                <?php if (empty($paidBills)): ?>
                    <p>No eligible bills found.</p>
                    <a href="refund.php" class="btn ghost">Back</a>
                <?php else: ?>

                    <form method="post" enctype="multipart/form-data" class="form">

                        <div class="form-field">
                            <label>Select Bill</label>
                            <select name="bill_id" required>
                                <option value="">Choose bill</option>
                                <?php foreach ($paidBills as $bill): ?>
                                    <option value="<?= htmlspecialchars($bill['bill_id']) ?>">
                                        <?= htmlspecialchars($bill['bill_id']) ?> —
                                        <?= strtoupper($bill['bill_type']) ?> —
                                        RM <?= number_format((float) $bill['bill_amount'], 2) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-field">
                            <label>Refund Reason</label>
                            <textarea name="reason" rows="4" required></textarea>
                        </div>

                        <div class="form-field">
                            <label>Upload Proof (PDF / Image)</label>
                            <input type="file" name="proof" accept=".jpg,.jpeg,.png,.pdf" required>
                        </div>

                        <div class="form-actions">
                            <a href="refund.php" class="btn ghost">Cancel</a>
                            <button type="submit" class="btn primary">Send Refund Email</button>
                        </div>

                    </form>
                <?php endif; ?>
            </section>
        </main>
    </div>
</body>

</html>