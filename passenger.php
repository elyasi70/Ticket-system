<?php
session_start();
require 'db.php';

// اضافه کردن کتابخانه تبدیل تاریخ شمسی
function gregorian_to_jalali($gy, $gm, $gd, $mod = '')
{
    $g_d_m = array(0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334);
    $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
    $days = 355666 + (365 * $gy) + ((int)(($gy2 + 3) / 4)) - ((int)(($gy2 + 99) / 100)) + ((int)(($gy2 + 399) / 400)) + $gd + $g_d_m[$gm - 1];
    $jy = -1595 + (33 * ((int)($days / 12053)));
    $days %= 12053;
    $jy += 4 * ((int)($days / 1461));
    $days %= 1461;
    if ($days > 365) {
        $jy += (int)(($days - 1) / 365);
        $days = ($days - 1) % 365;
    }
    if ($days < 186) {
        $jm = 1 + (int)($days / 31);
        $jd = 1 + ($days % 31);
    } else {
        $jm = 7 + (int)(($days - 186) / 30);
        $jd = 1 + (($days - 186) % 30);
    }
    return ($mod == '') ? array($jy, $jm, $jd) : $jy . $mod . $jm . $mod . $jd;
}

// تاریخ امروز به شمسی
$today_gregorian = date('Y-m-d');
list($gy, $gm, $gd) = explode('-', $today_gregorian);
$today_jalali = gregorian_to_jalali($gy, $gm, $gd, '/');

// مسیر انتخاب‌شده
$route = $_GET['route'] ?? ($_POST['route'] ?? '');
$city = '';
if ($route === 'بندرعباس → هرمز') {
    $city = 'بندرعباس';
} elseif ($route === 'هرمز → بندرعباس') {
    $city = 'هرمز';
}

// اگر هنوز آرایه‌ی مسافران ساخته نشده، ایجادش کن
if (!isset($_SESSION['selected_passengers'])) {
    $_SESSION['selected_passengers'] = [];
}

// بررسی ارسال فرم جستجو
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['national_id'])) {
    $national_id = $_POST['national_id'];
    $year = $_POST['birth_year'];
    $month = $_POST['birth_month'];
    $day = $_POST['birth_day'];
    
    // اطمینان از دو رقمی بودن ماه و روز
    $month = str_pad($month, 2, '0', STR_PAD_LEFT);
    $day = str_pad($day, 2, '0', STR_PAD_LEFT);
    
    $birth_date = "$year-$month-$day";

    $sql = "SELECT * FROM passengers WHERE national_id=? AND birth_date=?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ss", $national_id, $birth_date);
    $stmt->execute();
    $result = $stmt->get_result();
    $passenger = $result->fetch_assoc();

    if ($passenger) {
        // اگر قبلاً در لیست نبوده، اضافه کن
        $already = false;
        foreach ($_SESSION['selected_passengers'] as $p) {
            if ($p['id'] == $passenger['id']) {
                $already = true;
                break;
            }
        }
        if (!$already) {
            $_SESSION['selected_passengers'][] = $passenger;
            $error = "✅ مسافر با موفقیت اضافه شد";
        } else {
            $error = "⚠️ این مسافر قبلاً اضافه شده است";
        }
    } else {
        $error = "❌ اطلاعات وارد شده یافت نشد. لطفاً از صحت کد ملی و تاریخ تولد اطمینان حاصل کنید.";
    }
}

// حذف مسافر از لیست
if (isset($_GET['remove'])) {
    $remove_id = $_GET['remove'];
    $_SESSION['selected_passengers'] = array_filter($_SESSION['selected_passengers'], function($p) use ($remove_id) {
        return $p['id'] != $remove_id;
    });
    header("Location: passenger.php?route=" . urlencode($route));
    exit;
}

// پردازش پرداخت
$payment_success = false;
$payment_error = '';
$payment_data = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['process_payment'])) {
    $passengers = $_SESSION['selected_passengers'] ?? [];
    $count = count($passengers);
    $ticket_price = 1500;
    $total_price = $count * $ticket_price;

    if ($count > 0 && $total_price > 0) {
        // ارسال درخواست پرداخت به سرور
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => 'http://localhost:3000/api/payment',
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(['amount' => $total_price]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT => 60
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response !== false) {
            $result = json_decode($response, true);
            
            if ($result['success']) {
                $payment_success = true;
                $payment_data = $result['data'];
                
                // ذخیره اطلاعات پرداخت در session
                $_SESSION['payment_data'] = $payment_data;
                $_SESSION['payment_success'] = true;
                $_SESSION['route'] = $route;
                
                // ریدایرکت به همان صفحه با پارامتر success برای پرینت خودکار
                header("Location: passenger.php?route=" . urlencode($route) . "&payment_success=true");
                exit;
            } else {
                $payment_error = $result['error'] ?? 'خطای نامشخص در پرداخت';
            }
        } else {
            $payment_error = 'خطا در ارتباط با سرور پرداخت';
        }
    } else {
        $payment_error = 'مبلغ پرداخت نامعتبر است';
    }
}

// پاک کردن session بعد از پرداخت موفق
if (isset($_GET['clear_session'])) {
    unset($_SESSION['selected_passengers']);
    unset($_SESSION['payment_data']);
    unset($_SESSION['payment_success']);
    unset($_SESSION['route']);
    header("Location: index.php");
    exit;
}

$passengers = $_SESSION['selected_passengers'] ?? [];
$count = count($passengers);
$ticket_price = 1500;
$total_price = $count * $ticket_price;

// بررسی آیا پرداخت موفق بوده از طریق پارامتر URL
$show_success_message = isset($_GET['payment_success']) && $_GET['payment_success'] === 'true';
$payment_success = $show_success_message;
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>اطلاعات مسافران و پرداخت</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jsbarcode/3.11.5/JsBarcode.all.min.js"></script>
    <style>
        body {
            background: linear-gradient(135deg, #00b4d8, #0096c7, #0077b6);
            font-family: "Vazir", sans-serif;
            display: flex;
            justify-content: center;
            align-items: flex-start;
            padding: 15px;
            min-height: 100vh;
            margin: 0;
            color: white;
        }
        .container {
            width: 450px;
            background: rgba(255,255,255,0.1);
            padding: 25px;
            border-radius: 18px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.25);
            text-align: center;
        }
        h1 {
            margin-bottom: 15px;
            font-size: 1.6em;
            font-family: "Titr", sans-serif;
        }
        .route-info {
            background: rgba(255,255,255,0.15);
            padding: 8px;
            border-radius: 8px;
            margin-bottom: 15px;
            text-align: center;
            border: 1px solid rgba(255,255,255,0.2);
        }
        .route-info h3 {
            margin: 0 0 6px 0;
            font-size: 1em;
            color: #fff;
            font-family: "Titr", sans-serif;
        }
        .route-info p {
            margin: 0;
            font-size: 0.9em;
            font-weight: bold;
            color: #e0f7ff;
            font-family: "Titr", sans-serif;
        }
        .form-group {
            margin-bottom: 15px;
            text-align: right;
        }
        .form-group label {
            display: block;
            margin-bottom: 6px;
            font-size: 0.9em;
            color: #e0f7ff;
            font-family: "B Nazanin", sans-serif;
        }
        input, select {
            width: 100%;
            padding: 10px;
            margin: 5px 0;
            border-radius: 8px;
            border: none;
            font-size: 0.9em;
            font-family: "Vazir", sans-serif;
            box-sizing: border-box;
        }
        .national-id-input, .birth-year-input {
            width: 100%;
            padding: 10px;
            font-size: 0.9em;
            height: 42px;
            text-align: center;
        }
        .dob-container {
            display: flex;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 10px;
        }
        .dob-container input, .dob-container select {
            flex: 1;
            padding: 10px;
            font-size: 0.85em;
            height: 42px;
            text-align: center;
        }
        
        /* استایل کیبورد مجازی - چپ به راست */
        .virtual-keyboard {
            background: rgba(255,255,255,0.15);
            border-radius: 10px;
            padding: 10px;
            margin-top: 8px;
            border: 1px solid rgba(255,255,255,0.2);
            direction: ltr;
        }
        .keyboard-row {
            display: flex;
            justify-content: center;
            gap: 6px;
            margin-bottom: 6px;
        }
        .keyboard-key {
            flex: 1;
            background: white;
            color: #0077b6;
            border: none;
            padding: 8px 0;
            font-size: 1em;
            border-radius: 6px;
            cursor: pointer;
            font-weight: bold;
            transition: all 0.2s;
            min-width: 35px;
            font-family: "Titr", sans-serif;
        }
        .keyboard-key:hover {
            background: #0077b6;
            color: white;
            transform: scale(1.05);
        }
        .keyboard-key:active {
            transform: scale(0.95);
        }
        .keyboard-key.clear {
            background: #ff6b6b;
            color: white;
        }
        .keyboard-key.clear:hover {
            background: #ff5252;
        }
        .keyboard-key.backspace {
            background: #ffa726;
            color: white;
        }
        .keyboard-key.backspace:hover {
            background: #ff9800;
        }
        .active-field {
            background: #e3f2fd !important;
            border: 2px solid #0077b6 !important;
            color: #0077b6 !important;
        }
        
        .btn {
            background: white;
            color: #0077b6;
            border: none;
            padding: 12px;
            font-size: 1em;
            border-radius: 10px;
            cursor: pointer;
            margin-top: 8px;
            transition: 0.3s;
            width: 100%;
            font-weight: bold;
            font-family: "Titr", sans-serif;
        }
        .btn:hover {
            background: #0077b6;
            color: white;
            transform: translateY(-2px);
        }
        .btn-pay {
            background: #4CAF50;
            color: white;
        }
        .btn-pay:hover {
            background: #45a049;
        }
        
        .passenger-list {
            margin-top: 20px;
            text-align: right;
            background: rgba(255,255,255,0.15);
            border-radius: 10px;
            padding: 18px;
        }
        .passenger-item {
            display: flex;
            justify-content: space-between;
            background: rgba(255,255,255,0.1);
            padding: 10px;
            border-radius: 8px;
            margin-top: 6px;
            align-items: center;
            font-size: 0.9em;
            font-family: "B Nazanin", sans-serif;
        }
        .remove-btn {
            color: #ffcccc;
            text-decoration: none;
            font-size: 0.8em;
            background: rgba(255,0,0,0.3);
            padding: 4px 8px;
            border-radius: 4px;
            font-family: "Vazir", sans-serif;
        }
        .remove-btn:hover {
            background: rgba(255,0,0,0.5);
        }
        .error { 
            color: #ffaaaa; 
            margin-top: 8px; 
            background: rgba(255,0,0,0.2);
            padding: 8px;
            border-radius: 6px;
            font-size: 0.85em;
            font-family: "B Nazanin", sans-serif;
        }
        .success { 
            color: #aaffaa; 
            margin-top: 8px; 
            background: rgba(0,255,0,0.2);
            padding: 8px;
            border-radius: 6px;
            font-size: 0.85em;
            font-family: "B Nazanin", sans-serif;
        }
        footer {
            margin-top: 20px;
            font-size: 0.8em;
            opacity: 0.8;
            font-family: "B Nazanin", sans-serif;
        }
        .price-section {
            background: rgba(255,255,255,0.2);
            padding: 15px;
            border-radius: 10px;
            margin: 15px 0;
            text-align: center;
        }
        .price-section h3 {
            margin-top: 0;
            font-size: 1em;
            font-family: "Titr", sans-serif;
        }
        .total-price {
            font-size: 1.2em;
            font-weight: bold;
            margin: 12px 0;
            color: #fff;
            font-family: "B Nazanin", sans-serif;
        }
        .payment-section {
            margin-top: 15px;
            padding: 15px;
            background: rgba(255,255,255,0.1);
            border-radius: 10px;
        }
        .payment-section h3 {
            margin-top: 0;
            font-size: 1em;
            font-family: "Titr", sans-serif;
        }
        
        .loading {
            display: none;
            margin: 12px 0;
            padding: 12px;
            background: rgba(255,255,255,0.1);
            border-radius: 6px;
            text-align: center;
        }
        .spinner {
            border: 2px solid rgba(255,255,255,0.3);
            border-radius: 50%;
            border-top: 2px solid white;
            width: 18px;
            height: 18px;
            animation: spin 1s linear infinite;
            margin: 0 auto;
        }
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* استایل مخصوص چاپ */
        @media print {
            body {
                background: white !important;
                color: black !important;
                margin: 0 !important;
                padding: 5px !important;
                font-family: "B Nazanin", "Tahoma", sans-serif !important;
            }
            .no-print {
                display: none !important;
            }
            .tickets-container {
                display: block !important;
                width: 95% !important;
            }
            .ticket {
                display: block !important;
                width: 90% !important;
                max-width: 320px !important;
                margin: 0 auto 6mm auto !important;
                padding: 8px !important;
                background: white !important;
                color: black !important;
                border: 1px solid #000 !important;
                border-radius: 6px !important;
                box-shadow: 0 1px 2px rgba(0,0,0,0.1) !important;
                page-break-inside: avoid !important;
            }
            .ticket-separator {
                height: 6mm !important;
                border-bottom: 1px dashed #ccc !important;
                margin: 6mm 0 !important;
                display: block !important;
            }
            .barcode {
                width: 95% !important;
                height: 40px !important;
            }
        }
        
        .ticket {
            display: none;
        }
        .ticket-separator {
            display: none;
        }
    </style>
</head>
<body>
    <div class="container no-print">
        <h1>🎫 اطلاعات مسافران و پرداخت</h1>
        
        <div class="route-info">
            <h3>📍 مسیر انتخابی</h3>
            <p><?php echo htmlspecialchars($route); ?></p>
        </div>

        <form method="post" id="passengerForm">
            <input type="hidden" name="route" value="<?php echo htmlspecialchars($route); ?>">
            
            <div class="form-group">
                <label for="national_id">کد ملی:</label>
                <input type="text" name="national_id" id="national_id" placeholder="کد ملی را وارد کنید" required class="national-id-input" readonly>
            </div>
            
            <div class="form-group">
                <label>تاریخ تولد:</label>
                <div class="dob-container">
                    <input type="text" name="birth_year" id="birth_year" placeholder="سال (مثلاً 1375)" required maxlength="4" class="birth-year-input" readonly>
                    <select name="birth_month" required>
                       <option value="">ماه</option>
                       <?php for($m=1;$m<=12;$m++) echo "<option value='$m'>$m</option>"; ?>
                    </select>
                    <select name="birth_day" required>
                       <option value="">روز</option>
                       <?php for($d=1;$d<=31;$d++) echo "<option value='$d'>$d</option>"; ?>
                    </select>
                </div>
            </div>

            <div class="virtual-keyboard">
                <div class="keyboard-row">
                    <button type="button" class="keyboard-key" data-key="1">1</button>
                    <button type="button" class="keyboard-key" data-key="2">2</button>
                    <button type="button" class="keyboard-key" data-key="3">3</button>
                </div>
                <div class="keyboard-row">
                    <button type="button" class="keyboard-key" data-key="4">4</button>
                    <button type="button" class="keyboard-key" data-key="5">5</button>
                    <button type="button" class="keyboard-key" data-key="6">6</button>
                </div>
                <div class="keyboard-row">
                    <button type="button" class="keyboard-key" data-key="7">7</button>
                    <button type="button" class="keyboard-key" data-key="8">8</button>
                    <button type="button" class="keyboard-key" data-key="9">9</button>
                </div>
                <div class="keyboard-row">
                    <button type="button" class="keyboard-key backspace" data-action="backspace">⌫</button>
                    <button type="button" class="keyboard-key" data-key="0">0</button>
                    <button type="button" class="keyboard-key clear" data-action="clear">پاک کردن</button>
                </div>
            </div>

            <button type="submit" class="btn">➕ افزودن مسافر</button>
        </form>

        <?php if ($error): ?>
            <div class="error"><?php echo $error; ?></div>
        <?php endif; ?>

        <?php if (!empty($passengers)): ?>
            <div class="passenger-list">
                <h3 style="font-family: 'Titr', sans-serif;">👥 مسافران انتخاب‌شده (<?php echo $count; ?> نفر)</h3>
                <?php foreach ($passengers as $p): ?>
                    <div class="passenger-item">
                        <span><?php echo htmlspecialchars($p['first_name'] . ' ' . $p['last_name']); ?> - کد ملی: <?php echo $p['national_id']; ?></span>
                        <a href="?route=<?php echo urlencode($route); ?>&remove=<?php echo $p['id']; ?>" class="remove-btn">حذف</a>
                    </div>
                <?php endforeach; ?>

                <div class="price-section">
                    <h3>💰 محاسبه قیمت</h3>
                    <div style="display: flex; justify-content: space-between; margin: 8px 0; font-size: 0.9em; font-family: 'B Nazanin', sans-serif;">
                        <span>قیمت هر بلیط:</span>
                        <span><?php echo number_format($ticket_price); ?> تومان</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin: 8px 0; font-size: 0.9em; font-family: 'B Nazanin', sans-serif;">
                        <span>تعداد مسافران:</span>
                        <span><?php echo $count; ?> نفر</span>
                    </div>
                    <div class="total-price">
                        💵 مبلغ قابل پرداخت: <?php echo number_format($total_price); ?> تومان
                    </div>
                </div>

                <div class="payment-section">
                    <h3>💳 پرداخت آنلاین</h3>
                    
                    <?php if ($show_success_message): ?>
                        <div class="success">
                            <div style="font-size: 1.8em;">✅</div>
                            <h3>پرداخت با موفقیت انجام شد</h3>
                            <button class="btn" onclick="printAllTickets()">🖨 چاپ همه بلیط‌ها</button>
                            <a href="?clear_session=true" class="btn">🏠 بازگشت به صفحه اصلی</a>
                        </div>
                    <?php elseif ($payment_error): ?>
                        <div class="error">
                            <div style="font-size: 1.8em;">❌</div>
                            <h3>خطا در پرداخت</h3>
                            <p><?php echo $payment_error; ?></p>
                            <button class="btn" onclick="retryPayment()">🔄 تلاش مجدد</button>
                        </div>
                    <?php else: ?>
                        <form method="post" id="paymentForm">
                            <input type="hidden" name="process_payment" value="1">
                            <input type="hidden" name="route" value="<?php echo htmlspecialchars($route); ?>">
                            <button type="submit" class="btn btn-pay" id="payButton">
                                💳 پرداخت <?php echo number_format($total_price); ?> تومان
                            </button>
                        </form>
                        
                        <div id="loading" class="loading">
                            <div class="spinner"></div>
                            <p style="font-size: 0.9em;">⏳ در حال اتصال به کارتخوان...</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <footer>
            © 2025 اسکله مسافری خلیج فارس<br>
            <small>گروه نرم افزاری ابتکار اندیشان قشم</small>
        </footer>
    </div>

    <!-- بخش بلیط‌ها برای چاپ -->
    <?php if ($show_success_message): ?>
        <div class="tickets-container">
        <?php foreach ($passengers as $index => $p): ?>
        <div class="ticket">
            <div style="text-align: center; border-bottom: 1px solid #000; padding-bottom: 3px; margin-bottom: 3px; position: relative;">
                <!-- لوگو در گوشه بالا سمت راست -->
                <div style="position: absolute; Right: 10px; top: 5px;">
                    <img src="ToseeTaavon-vector-logo.png" alt="لوگو" style="width: 40px; height: 40px;">
                </div>
                <h2 style="color: #000; margin: 0 0 1px 0; font-family: 'Titr', sans-serif; font-size: 16px;">اسکله مسافری خلیج فارس</h2>
                <p style="color: #000; margin: 0; font-family: 'B Nazanin', sans-serif; font-size: 12px;">گروه نرم افزاری ابتکار اندیشان قشم</p>
            </div>
            
            <div style="margin-bottom: 3px; padding: 3px; background: #f9f9f9; border-radius: 3px;">
                <h3 style="color: #0077b6; margin: 0 0 1px 0; border-bottom: 1px solid #ddd; padding-bottom: 1px; font-family: 'Titr', sans-serif; font-size: 14px; font-weight: bold;">اطلاعات سفر</h3>
                <div style="display: flex; justify-content: space-between; margin: 0; font-family: 'B Nazanin', sans-serif; font-size: 12px; line-height: 1.2;">
                    <span>مسیر:</span>
                    <span><strong><?php echo htmlspecialchars($route); ?></strong></span>
                </div>
                <div style="display: flex; justify-content: space-between; margin: 0; font-family: 'B Nazanin', sans-serif; font-size: 12px; line-height: 1.2;">
                    <span>تاریخ:</span>
                    <span><strong><?php echo $today_jalali; ?></strong></span>
                </div>
            </div>
            
            <div style="margin-bottom: 2px; padding: 3px; background: #f9f9f9; border-radius: 3px;">
                <h3 style="color: #0077b6; margin: 0 0 1px 0; border-bottom: 1px solid #ddd; padding-bottom: 1px; font-family: 'Titr', sans-serif; font-size: 14px; font-weight: bold;">اطلاعات مسافر</h3>
                <div style="display: flex; justify-content: space-between; margin: 0; font-family: 'B Nazanin', sans-serif; font-size: 12px; line-height: 1.2;">
                    <span>نام و نام خانوادگی:</span>
                    <span><strong><?php echo htmlspecialchars($p['first_name'] . ' ' . $p['last_name']); ?></strong></span>
                </div>
                <div style="display: flex; justify-content: space-between; margin: 0; font-family: 'B Nazanin', sans-serif; font-size: 12px; line-height: 1.2;">
                    <span>کد ملی:</span>
                    <span><strong><?php echo $p['national_id']; ?></strong></span>
                </div>
            </div>
            
            <div style="margin-bottom: 2px; padding: 3px; background: #f9f9f9; border-radius: 3px; text-align: center;">
                <!-- فقط بارکد بدون متن -->
                <svg class="barcode"
                    jsbarcode-value="<?php echo $p['national_id']; ?>"
                    jsbarcode-textmargin="0"
                    jsbarcode-fontoptions="bold"
                    jsbarcode-font="OCRB"
                    jsbarcode-height="35"
                    jsbarcode-displayvalue="false">
                </svg>
            </div>
            
            <div style="margin-bottom: 3px; padding: 3px; background: #f9f9f9; border-radius: 3px;">
                <h3 style="color: #000000ff; margin: 0 0 1px 0; border-bottom: 1px solid #ddd; padding-bottom: 1px; font-family: 'Titr', sans-serif; font-size: 14px; font-weight: bold;">اطلاعات پرداخت</h3>
                <div style="display: flex; justify-content: space-between; margin: 0; font-family: 'B Nazanin', sans-serif; font-size: 12px; line-height: 1.2;">
                    <span>مبلغ:</span>
                    <span><strong><?php echo number_format($ticket_price); ?> تومان</strong></span>
                </div>
                <div style="display: flex; justify-content: space-between; font-weight: bold; font-size: 13px; border-top: 1px solid #000000ff; padding-top: 1px; margin-top: 2px; color: #010b11ff; font-family: 'B Nazanin', sans-serif; line-height: 1.2;">
                    <span>وضعیت:</span>
                    <span>پرداخت موفق</span>
                </div>
            </div>
            
            <div style="text-align: center; margin-top: 3px; padding-top: 2px; border-top: 1px solid #ddd;">
                <p style="color: #666; font-size: 10px; font-family: 'B Nazanin', sans-serif; margin: 0; line-height: 1.1;">
                    لطفاً این بلیط را در زمان سفر همراه داشته باشید<br>
                    © 2025 اسکله مسافری خلیج فارس
                </p>
            </div>
        </div>

        <!-- جداکننده بین بلیط‌ها - 6mm فاصله -->
        <?php if ($index < count($passengers) - 1): ?>
        <div class="ticket-separator"></div>
        <?php endif; ?>

        <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            let activeField = document.getElementById('national_id');
            
            // فعال کردن فیلدها برای کلیک
            document.getElementById('national_id').addEventListener('click', function() {
                setActiveField('national_id');
            });
            
            document.getElementById('birth_year').addEventListener('click', function() {
                setActiveField('birth_year');
            });
            
            // دکمه‌های عددی
            document.querySelectorAll('.keyboard-key[data-key]').forEach(button => {
                button.addEventListener('click', function() {
                    if (activeField) {
                        const key = this.getAttribute('data-key');
                        const maxLength = activeField.id === 'national_id' ? 10 : 4;
                        
                        if (activeField.value.length < maxLength) {
                            activeField.value += key;
                            
                            // پرش خودکار وقتی فیلد پر شد
                            if (activeField.value.length >= maxLength) {
                                if (activeField.id === 'national_id') {
                                    setActiveField('birth_year');
                                } else {
                                    setActiveField('national_id');
                                }
                            }
                        }
                    }
                });
            });
            
            // دکمه پاک کردن
            document.querySelector('.keyboard-key.clear').addEventListener('click', function() {
                if (activeField) {
                    activeField.value = '';
                }
            });
            
            // دکمه حذف
            document.querySelector('.keyboard-key.backspace').addEventListener('click', function() {
                if (activeField) {
                    activeField.value = activeField.value.slice(0, -1);
                }
            });
            
            function setActiveField(fieldId) {
                // حذف highlight از همه فیلدها
                document.getElementById('national_id').classList.remove('active-field');
                document.getElementById('birth_year').classList.remove('active-field');
                
                // highlight فیلد انتخاب شده
                activeField = document.getElementById(fieldId);
                activeField.classList.add('active-field');
            }
            
            // غیرفعال کردن کیبورد معمولی
            document.querySelectorAll('#national_id, #birth_year').forEach(field => {
                field.addEventListener('keydown', function(e) {
                    e.preventDefault();
                });
            });
            
            // تنظیم اولیه
            setActiveField('national_id');
            
            // تولید بارکدها (بدون نمایش متن)
            JsBarcode(".barcode", {
                format: "CODE128",
                displayValue: false,
                height: 35,
                margin: 0
            }).init();
            
            // اگر پرداخت موفق بوده، به صورت خودکار پرینت بگیر
            <?php if ($show_success_message): ?>
            setTimeout(function() {
                printAllTickets();
            }, 1000);
            <?php endif; ?>
        });
        
        // مدیریت پرداخت
        document.getElementById('paymentForm')?.addEventListener('submit', function(e) {
            e.preventDefault();
            const payButton = document.getElementById('payButton');
            const loading = document.getElementById('loading');
            
            payButton.disabled = true;
            payButton.innerHTML = '⏳ در حال پردازش...';
            loading.style.display = 'block';
            
            this.submit();
        });

        function retryPayment() {
            location.reload();
        }

        function printAllTickets() {
            window.print();
        }
        
        // بعد از پرینت، کاربر به صفحه اصلی هدایت شود
        window.onafterprint = function() {
            setTimeout(function() {
                window.location.href = '?clear_session=true';
            }, 500);
        };
    </script>
</body>
</html>