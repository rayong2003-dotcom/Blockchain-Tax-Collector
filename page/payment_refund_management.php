<?php include 'payment_restricted.php'; ?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Payment & Refund Management — Blockchain Tax Collector</title>
    <link rel="stylesheet" href="../css/styles.css" />
    <link rel="stylesheet" href="../css/payment_refund_management.css" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet" />
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

</head>

<body>
    <div class="dashboard-container">
        <?php
        require '../component/require.php';
        require '../config/database.php';
        include '../reuse/sidebarPage.php';



        $allPayments = [];
        $pendingRefunds = [];
        $totalPaymentsVal = 0;
        $totalRefundsVal = 0;
        $totalRefundsCount = 0;

        try {
            $billCollection = $db->bill ?? null;
            if ($billCollection) {
                $billResults = $billCollection->find([], ['sort' => ['_id' => -1]]);
                foreach ($billResults as $billDoc) {
                    $billStatus = strtolower($billDoc['bill_status'] ?? 'pending');
                    if ($billStatus === 'paid' || $billStatus === 'completed') {
                        $billAmount = 0;
                        if (isset($billDoc['bill_amount'])) {
                            $rawAmount = $billDoc['bill_amount'];
                            if (is_array($rawAmount)) {
                                $rawAmount = $rawAmount['$numberDouble'] ?? $rawAmount['$numberInt'] ?? 0;
                            }
                            $billAmount = floatval($rawAmount);
                        }
                        $totalPaymentsVal += $billAmount;
                    }
                }
            }
        } catch (Exception $e) {
            error_log("Error calculating total revenue from bill table: " . $e->getMessage());
        }

        function processCollection($db, $collectionName, $taxType, $amountField, &$allPayments, &$pendingRefunds, &$totalPaymentsVal, &$totalRefundsVal, &$totalRefundsCount)
        {
            try {
                $collection = $db->$collectionName;
                $cursor = $collection->find([], ['sort' => ['_id' => -1], 'limit' => 50]); // Limit for performance
        
                foreach ($cursor as $doc) {

                    $id = (string) $doc['_id'];
                    $name = $doc['name'] ?? $doc['propertyOwner'] ?? $doc['owner_name'] ?? 'Unknown';


                    $rawAmount = $doc[$amountField] ?? 0;
                    if (is_array($rawAmount))
                        $rawAmount = $rawAmount['$numberDouble'] ?? $rawAmount['$numberInt'] ?? 0;
                    $amount = floatval($rawAmount);

                    $status = strtolower($doc['status'] ?? 'pending');
                    $createdAtRaw = $doc['createdAt'] ?? null;
                    $date = date('Y-m-d'); // fallback
        
                    if ($createdAtRaw instanceof UTCDateTime) {
                        $dt = $createdAtRaw->toDateTime();
                        $dt->setTimezone(new DateTimeZone('Asia/Kuala_Lumpur'));
                        $date = $dt->format('Y-m-d');
                    } elseif (is_string($createdAtRaw)) {
                        $ts = strtotime($createdAtRaw);
                        if ($ts !== false) {
                            $date = date('Y-m-d', $ts);
                        }
                    }

                    $record = [
                        'id' => $id,
                        'type' => $taxType,
                        'name' => $name,
                        'amount' => $amount,
                        'status' => $status,
                        'date' => $date,
                        'collection' => $collectionName
                    ];


                    $allPayments[] = $record;
                    $refundAmt = 0;
                    if (isset($doc['refundAmount'])) {
                        $rawRefundAmt = $doc['refundAmount'];
                        if (is_array($rawRefundAmt)) {
                            $rawRefundAmt = $rawRefundAmt['$numberDouble'] ?? $rawRefundAmt['$numberInt'] ?? 0;
                        }
                        $refundAmt = floatval($rawRefundAmt);
                    }

                    if ($refundAmt > 0) {
                        $totalRefundsVal += $refundAmt;
                    }

                    if (strpos($status, 'refund') !== false || $status === 'overpaid') {
                        if ($refundAmt > 0) {
                            $record['refundAmount'] = $refundAmt;
                            $pendingRefunds[] = $record;
                        }
                    }
                }
            } catch (Exception $e) {

            }
        }


        processCollection($db, 'efiling', 'Income Tax', 'totalTaxCharged', $allPayments, $pendingRefunds, $totalPaymentsVal, $totalRefundsVal, $totalRefundsCount);


        processCollection($db, 'landTax', 'Land Tax', 'amount_due', $allPayments, $pendingRefunds, $totalPaymentsVal, $totalRefundsVal, $totalRefundsCount);


        processCollection($db, 'assessment_tax', 'Assessment Tax', 'annual_taxl', $allPayments, $pendingRefunds, $totalPaymentsVal, $totalRefundsVal, $totalRefundsCount);


        processCollection($db, 'roadTax', 'Road Tax', 'amount', $allPayments, $pendingRefunds, $totalPaymentsVal, $totalRefundsVal, $totalRefundsCount);

        $pendingCases = count($pendingRefunds);
        ?>

        <div class="main-content">
            <header class="header">
                <div class="header-left">
                    <button class="menu-toggle"><i class="fas fa-bars"></i></button>
                    <div class="breadcrumb">
                        <span>Payment & Refund Management</span>
                    </div>
                </div>

                <div class="header-right">
                    <div class="user-profile" id="userProfile">
                        <img id="headerProfileAvatar" class="user-avatar" alt="Profile Picture" />
                        <i class="fas fa-chevron-down dropdown-icon"></i>
                        <div class="user-dropdown" id="userDropdown">
                            <a href="profile.php" class="dropdown-item">
                                <i class="fas fa-user"></i>
                                <span>Profile</span>
                            </a>
                            <div class="dropdown-divider"></div>
                            <div class="dropdown-item logout-item" id="logoutBtn">
                                <i class="fas fa-sign-out-alt"></i>
                                <span>Logout</span>
                            </div>
                        </div>
                    </div>
                </div>
            </header>

            <div class="payment-refund-container">
                <div class="page-header">
                    <div class="header-content">
                        <div class="title-section">
                            <h1>Payment & Refund Management</h1>
                            <p>Manage tax revenue and process disbursements</p>
                        </div>
                        <div class="header-stats">
                            <div class="stat-card">
                                <div class="stat-icon"><i class="fas fa-credit-card"></i></div>
                                <div class="stat-content">
                                    <h3>Total Revenue</h3>
                                    <p>RM <?php echo number_format($totalPaymentsVal, 2); ?></p>
                                </div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-icon"><i class="fas fa-undo"></i></div>
                                <div class="stat-content">
                                    <h3>Total Refunds</h3>
                                    <p id="totalRefunds">RM <?php echo number_format($totalRefundsVal, 2); ?></p>
                                </div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-icon"><i class="fas fa-clock"></i></div>
                                <div class="stat-content">
                                    <h3>Pending Refunds</h3>
                                    <p><?php echo $pendingCases; ?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="mainOptions" class="main-options">
                    <div class="options-grid">
                        <div class="option-card" onclick="navigateToPayment()">
                            <div class="option-icon"><i class="fas fa-file-invoice-dollar"></i></div>
                            <div class="option-content">
                                <h3>All Payment Records</h3>
                                <p>View comprehensive history of all tax payments collected.</p>
                            </div>
                            <div class="option-arrow"><i class="fas fa-arrow-right"></i></div>
                        </div>

                        <div class="option-card" onclick="navigateToRefund()">
                            <div class="option-icon"><i class="fas fa-hand-holding-usd"></i></div>
                            <div class="option-content">
                                <h3>Refund Processing</h3>
                                <p>Approve and disburse refunds for overpaid taxes.</p>
                            </div>
                            <div class="option-arrow"><i class="fas fa-arrow-right"></i></div>
                        </div>
                    </div>
                </div>

                <div id="paymentSection" class="management-section" style="display: none;">
                    <div class="section-header"
                        style="display:flex; justify-content:space-between; align-items:center; margin-bottom:15px;">
                        <h3><i class="fas fa-list"></i> All Payment Records</h3>
                        <button onclick="hideSection()"
                            style="padding:8px 15px; border:1px solid #ccc; background:white; border-radius:5px; cursor:pointer;">Back</button>
                    </div>

                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Tax Category</th>
                                <th>Taxpayer Name</th>
                                <th>Date</th>
                                <th>Amount</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($allPayments as $row):
                                $badgeClass = 'badge-income';
                                if ($row['type'] == 'Land Tax')
                                    $badgeClass = 'badge-land';
                                if ($row['type'] == 'Assessment Tax')
                                    $badgeClass = 'badge-assessment';
                                if ($row['type'] == 'Road Tax')
                                    $badgeClass = 'badge-road';
                                ?>
                                <tr>
                                    <td><span class="badge <?php echo $badgeClass; ?>"><?php echo $row['type']; ?></span>
                                    </td>
                                    <td><?php echo htmlspecialchars($row['name']); ?></td>
                                    <td><?php echo $row['date']; ?></td>
                                    <td>RM <?php echo number_format($row['amount'], 2); ?></td>
                                    <td><?php echo strtoupper($row['status']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div id="refundSection" class="management-section" style="display: none;">
                    <div class="section-header"
                        style="display:flex; justify-content:space-between; align-items:center; margin-bottom:15px;">
                        <h3><i class="fas fa-undo-alt"></i> Pending Refunds</h3>
                        <button onclick="hideSection()"
                            style="padding:8px 15px; border:1px solid #ccc; background:white; border-radius:5px; cursor:pointer;">Back</button>
                    </div>

                    <?php if (empty($pendingRefunds)): ?>
                        <div style="text-align:center; padding:40px; color:#666;">
                            <i class="fas fa-check-circle" style="font-size:40px; color:#10b981; margin-bottom:10px;"></i>
                            <p>No refunds pending action.</p>
                        </div>
                    <?php else: ?>
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Category</th>
                                    <th>Taxpayer</th>
                                    <th>Refund Amount</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pendingRefunds as $row):
                                    $badgeClass = 'badge-income';
                                    if ($row['type'] == 'Land Tax')
                                        $badgeClass = 'badge-land';
                                    if ($row['type'] == 'Assessment Tax')
                                        $badgeClass = 'badge-assessment';
                                    if ($row['type'] == 'Road Tax')
                                        $badgeClass = 'badge-road';
                                    ?>
                                    <tr>
                                        <td><span class="badge <?php echo $badgeClass; ?>"><?php echo $row['type']; ?></span>
                                        </td>
                                        <td><?php echo htmlspecialchars($row['name']); ?></td>
                                        <td style="color:#166534; font-weight:bold;">RM
                                            <?php echo number_format($row['refundAmount'] ?? 0, 2); ?></td>
                                        <td>
                                            <span
                                                style="background:#fef3c7; color:#b45309; padding:4px 8px; border-radius:4px; font-size:12px;">
                                                <?php echo strtoupper(str_replace('_', ' ', $row['status'])); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <button class="btn-action btn-refund"
                                                onclick="processRefund('<?php echo $row['id']; ?>', '<?php echo $row['collection']; ?>')">
                                                <i class="fas fa-check"></i> Approve
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>

            </div>
        </div>
    </div>

    <script src="../js/script.js"></script>
    <script>

        function navigateToPayment() {
            window.location.href = 'payment_management.php';
        }

        function navigateToRefund() {
            window.location.href = 'payment_refund.php';
        }

        function showSection(type) {
            // Keep this function for backward compatibility if needed
            document.getElementById('mainOptions').style.display = 'none';
            document.querySelectorAll('.management-section').forEach(el => el.classList.remove('active'));

            if (type === 'payment') {
                document.getElementById('paymentSection').classList.add('active');
            } else {
                document.getElementById('refundSection').classList.add('active');
            }
        }

        function hideSection() {
            document.querySelectorAll('.management-section').forEach(el => el.classList.remove('active'));
            document.getElementById('mainOptions').style.display = 'block';
        }

        function processRefund(id, collection) {
            Swal.fire({
                title: 'Approve Refund?',
                text: "This will mark the refund as PAID.",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#166534',
                confirmButtonText: 'Yes, Approve'
            }).then((result) => {
                if (result.isConfirmed) {
                    Swal.fire('Approved!', 'Refund has been processed.', 'success').then(() => location.reload());
                }
            })
        }
    </script>
</body>

</html>