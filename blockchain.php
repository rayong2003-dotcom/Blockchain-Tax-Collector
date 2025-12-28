<?php
session_start();
require 'config/database.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$userId = $_SESSION['user_id'];
$billIds = $_POST['bill_ids'] ?? [];

if (empty($billIds)) {
    header("Location: bill.php");
    exit;
}

$billCollection = $db->bill;

$bills = iterator_to_array($billCollection->find([
    'bill_id' => ['$in' => $billIds],
    'userId' => $userId,
    'bill_status' => 'Pending'
]));

$total = 0;
foreach ($bills as $b) {
    $total += (float) $b['bill_amount'];
}

$ethRateRM = 10000;
$ethAmount = $total / $ethRateRM;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Blockchain Payment</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <script src="https://cdn.jsdelivr.net/npm/web3@1.10.0/dist/web3.min.js"></script>

    <style>
        body {
            font-family: Inter, sans-serif;
            background: #f3f4f6;
            padding: 40px;
        }

        .card {
            max-width: 520px;
            margin: auto;
            background: #fff;
            padding: 24px;
            border-radius: 16px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
        }

        h2 {
            margin-bottom: 12px;
        }

        p {
            margin: 6px 0;
        }

        button {
            padding: 12px 20px;
            border-radius: 999px;
            border: none;
            cursor: pointer;
            font-weight: 600;
            margin-top: 10px;
            width: 100%;
        }

        .connect {
            background: #10b981;
            color: #fff;
        }

        .pay {
            background: #2563eb;
            color: #fff;
        }

        #account {
            font-size: 13px;
            margin: 6px 0 12px;
            color: #374151;
            word-break: break-all;
        }
    </style>
</head>

<body>

    <div class="card">
        <h2>Blockchain Tax Payment</h2>

        <p>Total Amount (RM): <b>RM <?= number_format($total, 2) ?></b></p>
        <p>
            Ethereum Amount:
            <b><?= number_format($ethAmount, 6) ?> ETH</b>
        </p>

        <button class="connect" onclick="connectWallet()">Connect MetaMask</button>
        <p id="account">Not connected</p>

        <button class="pay" onclick="payBlockchain()">Pay via Smart Contract</button>

        <form id="doneForm" method="post" action="blockchain_success.php">
            <?php foreach ($billIds as $id): ?>
                <input type="hidden" name="bill_ids[]" value="<?= htmlspecialchars($id) ?>">
            <?php endforeach; ?>
            <input type="hidden" name="txHash" id="txHash">
            <input type="hidden" name="payerAddress" id="payerAddress">
        </form>
    </div>

    <script>
        let account;

        const contractAddress = "0x9B460a194295Ca954439f4B61514c177E5d19Aec";

        const ABI = [
            { "inputs": [], "stateMutability": "nonpayable", "type": "constructor" },
            {
                "inputs": [],
                "name": "admin",
                "outputs": [{ "internalType": "address payable", "name": "", "type": "address" }],
                "stateMutability": "view",
                "type": "function"
            },
            {
                "inputs": [],
                "name": "payBill",
                "outputs": [],
                "stateMutability": "payable",
                "type": "function"
            },
            {
                "inputs": [{ "internalType": "address payable", "name": "_owner", "type": "address" }],
                "name": "refund",
                "outputs": [],
                "stateMutability": "payable",
                "type": "function"
            }
        ];

        async function connectWallet() {
            if (!window.ethereum) {
                alert("MetaMask is not installed");
                return;
            }

            const accounts = await ethereum.request({ method: "eth_requestAccounts" });
            account = accounts[0];
            document.getElementById("account").innerText = account;
        }

        async function payBlockchain() {
            if (!account) {
                alert("Please connect MetaMask first");
                return;
            }

            const web3 = new Web3(window.ethereum);
            const contract = new web3.eth.Contract(ABI, contractAddress);

            const ethAmount = "<?= number_format($ethAmount, 6, '.', '') ?>";
            const valueWei = web3.utils.toWei(ethAmount, "ether");

            try {
                const tx = await contract.methods.payBill().send({
                    from: account,
                    value: valueWei
                });

                document.getElementById("txHash").value = tx.transactionHash;
                document.getElementById("payerAddress").value = account;

                document.getElementById("doneForm").submit();
            } catch (err) {
                alert("Transaction cancelled or failed");
            }
        }
    </script>

</body>

</html>