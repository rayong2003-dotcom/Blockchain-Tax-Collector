<?php
require '../component/require.php';
require '../config/database.php';

$recordId = $_GET['id'] ?? null;
if (!$recordId) {
    die('Missing record ID');
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Blockchain Refund</title>
    <script src="https://cdn.jsdelivr.net/npm/web3@1.10.0/dist/web3.min.js"></script>
    <link rel="stylesheet" href="../css/styles.css">
    <style>
        .refund-box {
            max-width: 520px;
            margin: 80px auto;
            background: #fff;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, .1);
        }

        .refund-box h2 {
            margin-bottom: 20px;
        }

        .refund-box input {
            width: 100%;
            padding: 12px;
            margin-bottom: 16px;
        }

        .refund-actions {
            display: flex;
            gap: 12px;
        }

        button {
            padding: 12px 18px;
            border-radius: 8px;
            border: none;
            cursor: pointer;
        }

        .btn-primary {
            background: #3b82f6;
            color: white;
        }

        .btn-secondary {
            background: #6b7280;
            color: white;
        }
    </style>
</head>

<body>

    <div class="refund-box">
        <h2>Blockchain Refund</h2>

        <p><strong>Record ID:</strong> <?= htmlspecialchars($recordId) ?></p>

        <label>Refund Amount (MYR)</label>
        <input type="number" id="refundAmount" step="0.01" min="0.01">

        <label>Payer Wallet Address</label>
        <input type="text" id="payerAddress" placeholder="0x...">

        <div class="refund-actions">
            <button class="btn-primary" onclick="refundBlockchain()">Refund via Blockchain</button>
            <button class="btn-secondary" onclick="goBack()">Back</button>
        </div>

        <p id="status" style="margin-top:16px;"></p>
    </div>

    <script>
        const recordId = <?= json_encode($recordId) ?>;

        async function refundBlockchain() {
            if (!window.ethereum) {
                alert('MetaMask not detected');
                return;
            }

            const amountMYR = parseFloat(document.getElementById('refundAmount').value);
            const payer = document.getElementById('payerAddress').value;

            if (!amountMYR || amountMYR <= 0 || !payer) {
                alert('Invalid input');
                return;
            }

            // 🔁 Example fixed rate (you can replace with API)
            const ETH_RATE = 15000; // 1 ETH = RM15000
            const ethAmount = (amountMYR / ETH_RATE).toFixed(6);

            const web3 = new Web3(window.ethereum);
            await window.ethereum.request({ method: 'eth_requestAccounts' });

            const accounts = await web3.eth.getAccounts();
            const admin = accounts[0];

            document.getElementById('status').innerText = 'Sending transaction...';

            try {
                const tx = await web3.eth.sendTransaction({
                    from: admin,
                    to: payer,
                    value: web3.utils.toWei(ethAmount, 'ether')
                });

                // ✅ Update database AFTER blockchain success
                await fetch('../api/blockchain-refund-update.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        id: recordId,
                        refundAmount: amountMYR,
                        txHash: tx.transactionHash
                    })
                });

                document.getElementById('status').innerText =
                    'Refund successful! TX: ' + tx.transactionHash;

            } catch (err) {
                console.error(err);
                alert('Transaction failed');
            }
        }

        function goBack() {
            window.location.href = 'payment_road.php?id=' + encodeURIComponent(recordId);
        }
    </script>

</body>

</html>