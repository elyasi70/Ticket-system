<?php
session_start();

// 🔥 اصلاح شده: شرط رو ساده‌تر کردیم
if (!isset($_SESSION['payment_success']) || !$_SESSION['payment_success']) {
    header('Location: payment.php');
    exit;
}

// اگر فرم با POST نیومده یا لیست مسافران خالیه، به صفحه اصلی یا passenger بازگرد
$passengers = $_SESSION['selected_passengers'] ?? [];
if (empty($passengers)) {
    header('Location: index.php');
    exit;
}

// اطلاعات پرداخت
$payment_data = $_SESSION['payment_data'] ?? [];
$route = $_SESSION['route'] ?? '';

// تنظیمات قیمت
$ticket_price = 150000;
$count = count($passengers);
$total_price = $ticket_price * $count;

// تولید شماره بلیط
function generate_ticket_number($prefix = 'T') {
    $t = time();
    $rand = substr(md5(uniqid('', true)), 0, 6);
    return $prefix . '-' . $t . '-' . $rand;
}

$tickets = [];
foreach ($passengers as $p) {
    $tickets[] = [
        'passenger_id' => $p['id'],
        'name' => $p['first_name'] . ' ' . $p['last_name'],
        'ticket_no' => generate_ticket_number('BL')
    ];
}

// 🔥 پاک کردن session بعد از صدور بلیط
unset($_SESSION['selected_passengers']);
unset($_SESSION['payment_data']);
unset($_SESSION['payment_success']); // 🔥 این خط رو اضافه کنید
unset($_SESSION['route']);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>صدور بلیط — موفق</title>
    <style>
        body {
            background: linear-gradient(135deg,#0077b6,#0096c7,#00b4d8);
            font-family: "Vazir", sans-serif;
            color: #fff;
            display: flex;
            justify-content: center;
            padding-top: 40px;
            min-height: 100vh;
            margin: 0;
        }
        .card {
            width: 700px;
            background: rgba(255,255,255,0.08);
            border-radius: 14px;
            padding: 24px;
            box-shadow: 0 8px 30px rgba(0,0,0,0.3);
        }
        h1 { margin-top:0; font-size:1.6em; }
        .payment-info {
            background: rgba(76, 175, 80, 0.2);
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid #4CAF50;
        }
        .summary {
            background: rgba(255,255,255,0.06);
            padding: 12px;
            border-radius: 8px;
            margin-top: 12px;
        }
        .tickets {
            margin-top: 18px;
        }
        .ticket-item {
            background: rgba(255,255,255,0.04);
            padding: 10px;
            border-radius: 8px;
            display:flex;
            justify-content:space-between;
            align-items:center;
            margin-top:8px;
        }
        .btn {
            background: #fff;
            color: #0077b6;
            border: none;
            padding: 10px 16px;
            border-radius: 10px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            margin-top: 16px;
        }
    </style>
</head>
<body>
    <div class="card">
        <h1>✅ پرداخت و صدور بلیط با موفقیت انجام شد</h1>

        <div class="payment-info">
            <h3>📋 اطلاعات پرداخت:</h3>
            <p>شماره پیگیری: <strong><?php echo htmlspecialchars($payment_data['reference'] ?? '---'); ?></strong></p>
            <p>تاریخ پرداخت: <strong><?php echo htmlspecialchars($payment_data['timestamp'] ?? '---'); ?></strong></p>
            <p>مسیر: <strong><?php echo htmlspecialchars($route); ?></strong></p>
        </div>

        <div class="summary">
            <p>تعداد مسافران: <strong><?php echo $count; ?></strong></p>
            <p>قیمت هر بلیط: <strong><?php echo number_format($ticket_price); ?> تومان</strong></p>
            <p>مبلغ کل: <strong><?php echo number_format($total_price); ?> تومان</strong></p>
        </div>

        <div class="tickets">
            <h3>🎫 کدهای بلیط:</h3>
            <?php foreach ($tickets as $t): ?>
                <div class="ticket-item">
                    <div>
                        <div><strong><?php echo htmlspecialchars($t['name']); ?></strong></div>
                        <div style="font-size:0.9em; opacity:0.9">مسافر ID: <?php echo htmlspecialchars($t['passenger_id']); ?></div>
                    </div>
                    <div style="font-family: monospace; background: rgba(255,255,255,0.06); padding:8px 10px; border-radius:6px;">
                        <?php echo htmlspecialchars($t['ticket_no']); ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <a href="index.php" class="btn">بازگشت به صفحه اصلی</a>
        <a href="javascript:window.print()" class="btn" style="margin-right:8px;">چاپ رسید</a>
    </div>
</body>
</html>