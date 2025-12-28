<?php
require '../component/require.php';
require '../config/database.php';

$recordId = $_GET['id'] ?? null;

if (!$recordId) {
    header('Location: assessment_tax.php');
    exit;
}

$record = null;
$error = null;
$currentUserDepartment = '';
$currentUserRole = '';

if (isset($_SESSION['user_id'])) {
    $staffCollection = $db->staff;
    $staff = $staffCollection->findOne([
        '_id' => new MongoDB\BSON\ObjectId($_SESSION['user_id'])
    ]);

    if ($staff) {
        $currentUserDepartment = $staff['staffDepartment'] ?? '';
        $currentUserRole = $staff['staffRole'] ?? '';
    }
}

try {
    $assessmentCollection = $db->assessment_tax;

    // 1. Try _id as ObjectId
    if (preg_match('/^[a-f0-9]{24}$/i', $recordId)) {
        try {
            $record = $assessmentCollection->findOne([
                '_id' => new MongoDB\BSON\ObjectId($recordId)
            ]);
        } catch (Exception $e) {
            $record = $assessmentCollection->findOne(['_id' => $recordId]);
        }
    } else {
        $record = $assessmentCollection->findOne(['_id' => $recordId]);
    }

    // 2. Try "id" field
    if (!$record) {
        $record = $assessmentCollection->findOne(['id' => $recordId]);
    }

    if (!$record) {
        $error = 'Assessment tax record not found.';
    } else {
        $isAssigned = !empty($record['assignedStaffId'] ?? $record['assignee']['id'] ?? null);
        $isAccepted = !empty($record['acceptedAt'] ?? $record['acceptedById'] ?? null);

        // Already accepted — move to verification
        if ($isAccepted) {
            header('Location: assessment_tax_verification.php?id=' . urlencode($recordId));
            exit;
        }

        // Not allowed to access assignment that belongs to someone else
        if (
            $isAssigned &&
            !in_array($currentUserDepartment, ['System Administration Department'], true) &&
            $currentUserRole !== 'Director' &&
            $currentUserRole !== 'System Administrator'
        ) {
            $assignedStaffId = $record['assignedStaffId'] ?? ($record['assignee']['id'] ?? null);
            $currentStaffId = $staff['staffID'] ?? null;

            if ($assignedStaffId !== $currentStaffId) {
                $error = 'This assessment tax record is already assigned to another staff member.';
            }
        }
    }

} catch (Exception $e) {
    $error = 'Error loading assessment tax record: ' . $e->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accept'])) {
    try {
        $staffCollection = $db->staff;
        $userId = $_SESSION['user_id'];

        $staff = $staffCollection->findOne([
            '_id' => new MongoDB\BSON\ObjectId($userId)
        ]);

        if (!$staff) {
            throw new Exception('Staff not found');
        }

        $staffId = $staff['staffID'] ?? null;
        $staffName = $staff['staffName'] ?? $staff['name'] ?? 'Unknown';
        $staffDepartment = $staff['staffDepartment'] ?? null;

        // Allowed departments
        $allowedDepartments = ['Assessment Tax Department', 'System Administration Department'];
        if (!in_array($staffDepartment, $allowedDepartments, true)) {
            throw new Exception('Only Assessment Tax or System Admin staff can accept jobs');
        }

        $assignedStaffId = $record['assignedStaffId'] ?? ($record['assignee']['id'] ?? null);
        if (empty($assignedStaffId)) {
            $assignedStaffId = $staffId;
        }

        $updateData = [
            '$set' => [
                'acceptedAt' => new MongoDB\BSON\UTCDateTime(),
                'acceptedById' => $staffId,
                'acceptedByName' => $staffName
            ]
        ];

        // Set assignment if still empty
        if (empty($record['assignedStaffId'])) {
            $updateData['$set']['assignedStaffId'] = $staffId;
            $updateData['$set']['assignedStaffName'] = $staffName;
            $updateData['$set']['assignedAt'] = new MongoDB\BSON\UTCDateTime();
        }

        // Prepare query
        $query = [];
        if (preg_match('/^[a-f0-9]{24}$/i', $recordId)) {
            try {
                $query = ['_id' => new MongoDB\BSON\ObjectId($recordId)];
            } catch (Exception $e) {
                $query = ['_id' => $recordId];
            }
        } else {
            $query = ['_id' => $recordId];
        }

        $result = $assessmentCollection->updateOne($query, $updateData);

        if ($result->getMatchedCount() === 0) {
            $result = $assessmentCollection->updateOne(['id' => $recordId], $updateData);
        }

        if ($result->getModifiedCount() > 0) {
            header('Location: assessment_tax_verification.php?id=' . urlencode($recordId));
            exit;
        } else {
            $error = 'Failed to accept assessment tax job';
        }

    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Accept Assessment Tax Job — Blockchain Tax Collector</title>
    <link rel="stylesheet" href="../css/styles.css" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet"/>
    <style>
        .accept-container {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
            padding: 20px;
        }
        .accept-card {
            background: white;
            border-radius: 16px;
            padding: 48px;
            max-width: 500px;
            width: 100%;
            text-align: center;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
        }
        .accept-icon {
            font-size: 64px;
            color: #10b981;
            margin-bottom: 24px;
        }
        .accept-title {
            font-size: 28px;
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 16px;
        }
        .accept-message {
            font-size: 16px;
            color: #6b7280;
            margin-bottom: 32px;
            line-height: 1.6;
        }
        .accept-buttons {
            display: flex;
            gap: 12px;
            justify-content: center;
        }
        .accept-btn {
            padding: 12px 24px;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .accept-btn-success {
            background: #10b981;
            color: white;
        }
        .accept-btn-success:hover {
            background: #059669;
        }
        .accept-btn-cancel {
            background: #6b7280;
            color: white;
        }
        .accept-btn-cancel:hover {
            background: #4b5563;
        }
        .error-message {
            background: #fee2e2;
            color: #dc2626;
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 24px;
        }
    </style>
</head>
<body>
    <div class="accept-container">
        <div class="accept-card">
            <?php if ($error): ?>
                <div class="error-message">
                    <i class="fas fa-exclamation-circle"></i> 
                    <?php echo htmlspecialchars($error); ?>
                </div>
                <a href="assessment_tax.php" class="accept-btn accept-btn-cancel">
                    <i class="fas fa-arrow-left"></i> Go Back
                </a>
            <?php else: ?>
                <div class="accept-icon">
                    <i class="fas fa-question-circle"></i>
                </div>
                <h1 class="accept-title">Accept this job?</h1>
                <p class="accept-message">
                    If you accept, this Assessment Tax record will be assigned to you.  
                    Only you (and System Admin/Director) will be able to verify it.
                </p>
                <form method="POST" class="accept-buttons">
                    <button type="submit" name="accept" value="1" class="accept-btn accept-btn-success">
                        <i class="fas fa-check"></i> Accept
                    </button>
                    <a href="assessment_tax.php" class="accept-btn accept-btn-cancel">
                        <i class="fas fa-times"></i> Cancel
                    </a>
                </form>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
