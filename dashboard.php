<?php
// dashboard.php - FINAL VERSION WITH EMBEDDED CONNECTION SETTINGS AND LOGOUT LINK

// *** 1. บังคับให้ PHP แสดง Error (เมื่อ Debug เสร็จแล้วสามารถลบ 3 บรรทัดนี้ออกได้) ***
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// *** 2. ต้องเริ่ม Session ก่อนใช้งานเสมอสำหรับระบบที่มี Login/Logout ***
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ==========================================================
// 3. การตั้งค่าและการเชื่อมต่อฐานข้อมูล (กรุณาแก้ไข)
// ==========================================================
$DB_HOST = 'localhost';     // ที่อยู่เซิร์ฟเวอร์ฐานข้อมูล
$DB_USER = 's67160211';  // <--- *** แก้ไข: ชื่อผู้ใช้ฐานข้อมูลที่ถูกต้อง ***
$DB_PASS = 'pSMeWHnw'; // <--- *** แก้ไข: รหัสผ่านฐานข้อมูลที่ถูกต้อง ***
$DB_NAME = 's67160211';     // ชื่อ Database ที่มีตาราง dim_ และ fact_sales อยู่


// สร้างการเชื่อมต่อฐานข้อมูล
$mysqli = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);

// ตรวจสอบการเชื่อมต่อ
if ($mysqli->connect_error) {
    // ถ้าเชื่อมต่อล้มเหลว จะแสดง Error พร้อมคำแนะนำ
    die("Connection Failed: Please check DB_USER/DB_PASS/DB_HOST. Error: " . $mysqli->connect_error);
}

// ตั้งค่าภาษาและฟังก์ชันพื้นฐาน
$mysqli->set_charset("utf8");

// Helper function สำหรับการดึงข้อมูลทั้งหมด
function fetch_all_safe($mysqli, $sql) {
    $res = $mysqli->query($sql);
    if (!$res) {
        // หาก Query มีปัญหา ให้แจ้ง Error และส่งค่าว่าง
        error_log("SQL Error: " . $mysqli->error . " | Query: " . $sql);
        return []; 
    }
    $rows = [];
    while ($row = $res->fetch_assoc()) { $rows[] = $row; }
    $res->free();
    return $rows;
}

// Helper for number format
function nf($n) { return number_format((float)$n, 2); }


// ==========================================================
// 4. Query Data and Logic
// ==========================================================

// 1. KPI: ยอดขาย 30 วัน, จำนวนชิ้น, จำนวนผู้ซื้อ
$kpis = fetch_all_safe($mysqli, "
  SELECT
    (SELECT SUM(net_amount) FROM fact_sales WHERE date_key >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)) AS sales_30d,
    (SELECT SUM(quantity)   FROM fact_sales WHERE date_key >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)) AS qty_30d,
    (SELECT COUNT(DISTINCT customer_id) FROM fact_sales WHERE date_key >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)) AS buyers_30d
");
$kpi = $kpis ? $kpis[0] : ['sales_30d'=>0,'qty_30d'=>0,'buyers_30d'=>0];


// 2. Chart 1 (Daily): แนวโน้มยอดขายรายวัน
$dailySalesData = fetch_all_safe($mysqli, "
    SELECT dd.date_key, dd.weekday_name, SUM(fs.net_amount) AS net_sales 
    FROM fact_sales fs 
    INNER JOIN dim_date dd ON fs.date_key = dd.date_key 
    GROUP BY dd.date_key, dd.weekday_name 
    ORDER BY dd.date_key DESC 
    LIMIT 30 
");
$dailySalesData = array_reverse($dailySalesData);


// 3. Chart 2 (Category): สัดส่วนยอดขายตามหมวดหมู่
$category = fetch_all_safe($mysqli, "
    SELECT dp.category, SUM(fs.net_amount) AS net_sales 
    FROM fact_sales fs 
    INNER JOIN dim_product dp ON fs.product_id = dp.product_id 
    GROUP BY dp.category
");


// 4. Chart 3 (Region): ยอดขายตามภูมิภาค
$region = fetch_all_safe($mysqli, "
    SELECT ds.region, SUM(fs.net_amount) AS net_sales 
    FROM fact_sales fs 
    INNER JOIN dim_store ds ON fs.store_id = ds.store_id 
    GROUP BY ds.region
");

// 5. Chart 4 (Payment): วิธีการชำระเงิน
$payment = fetch_all_safe($mysqli, "
    SELECT payment_method, SUM(net_amount) AS net_sales 
    FROM fact_sales 
    GROUP BY payment_method
");

// 6. Chart 5 (Hourly): ยอดขายรายชั่วโมง
$hourly = fetch_all_safe($mysqli, "
    SELECT hour_of_day, SUM(net_amount) AS net_sales 
    FROM fact_sales 
    GROUP BY hour_of_day 
    ORDER BY hour_of_day ASC
");

// Queries ที่ไม่ใช้แล้วในโครงสร้างนี้ (ถูกกำหนดเป็นค่าว่าง)
$monthly = [];
$topProducts = [];
$newReturning = [];


// ปิดการเชื่อมต่อ
$mysqli->close();
?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Retail DW Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        /* CSS Fixes สำหรับ Layout และ Chart */
        body { background: #f8f9fa; color: #212529; }
        .card { border-radius: 0.5rem; }
        .kpi { font-size: 1.8rem; font-weight: 700; color: #0d6efd; }
        .sub { color: #6c757d; font-size: .9rem; }
        
        .chart-container {
            height: 350px; /* กำหนดความสูงคงที่สำหรับกราฟ */
            position: relative;
        }
        canvas {
            max-height: 100%;
            width: 100% !important; /* บังคับให้ใช้ความกว้าง 100% */
        }
    </style>
</head>
<body class="p-3 p-md-4">
    <div class="container-fluid">
        <div class="d-flex align-items-center justify-content-between mb-4">
            <h2 class="mb-0 text-primary">ยอดขาย (Retail DW) — Dashboard</h2>
            <div class="d-flex align-items-center">
                <span class="sub me-3">แหล่งข้อมูล: MySQL (mysqli)</span>
                <a href="logout.php" class="btn btn-sm btn-outline-danger">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-box-arrow-right" viewBox="0 0 16 16">
                      <path fill-rule="evenodd" d="M10 12.5a.5.5 0 0 1-.5.5h-8a.5.5 0 0 1-.5-.5v-9a.5.5 0 0 1 .5-.5h8a.5.5 0 0 1 .5.5v2a.5.5 0 0 0 1 0v-2A1.5 1.5 0 0 0 9.5 2h-8A1.5 1.5 0 0 0 0 3.5v9A1.5 1.5 0 0 0 1.5 14h8a1.5 1.5 0 0 0 1.5-1.5v-2a.5.5 0 0 0-1 0z"/>
                      <path fill-rule="evenodd" d="M15.854 8.354a.5.5 0 0 0 0-.708l-3-3a.5.5 0 1 0-.708.708L14.293 7.5H5.5a.5.5 0 0 0 0 1h8.793l-2.147 2.146a.5.5 0 0 0 .708.708z"/>
                    </svg>
                    Logout
                </a>
            </div>
        </div>
        <div class="row mb-4">
            <div class="col-lg-4 col-md-6 mb-3">
                <div class="card p-3 shadow-sm">
                    <h5>ยอดขาย 30 วัน</h5>
                    <div class="kpi">฿<?= nf($kpi['sales_30d']) ?></div>
                </div>
            </div>
            <div class="col-lg-4 col-md-6 mb-3">
                <div class="card p-3 shadow-sm">
                    <h5>จำนวนชิ้นขาย 30 วัน</h5>
                    <div class="kpi"><?= number_format((int)$kpi['qty_30d']) ?> ชิ้น</div>
                </div>
            </div>
            <div class="col-lg-4 col-md-12 mb-3">
                <div class="card p-3 shadow-sm">
                    <h5>จำนวนผู้ซื้อ 30 วัน</h5>
                    <div class="kpi"><?= number_format((int)$kpi['buyers_30d']) ?> คน</div>
                </div>
            </div>
        </div>

        <div class="row mb-4">
            <div class="col-12">
                <div class="card p-3 shadow-sm">
                    <h5 class="mb-2">Chart 1: แนวโน้มยอดขายรายวัน (30 วันล่าสุด)</h5>
                    <div class="chart-container">
                        <canvas id="chartDailySales"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <div class="row mb-4">
            <div class="col-lg-6 col-md-12 mb-3">
                <div class="card p-3 shadow-sm">
                    <h5 class="mb-2">Chart 2: สัดส่วนยอดขายตามหมวดหมู่</h5>
                    <div class="chart-container" style="height: 400px;">
                        <canvas id="chartCategory"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-lg-6 col-md-12 mb-3">
                <div class="card p-3 shadow-sm">
                    <h5 class="mb-2">Chart 3: ยอดขายตามภูมิภาค</h5>
                    <div class="chart-container">
                        <canvas id="chartRegion"></canvas>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="row mb-4">
            <div class="col-lg-6 col-md-12 mb-3">
                <div class="card p-3 shadow-sm">
                    <h5 class="mb-2">Chart 4: วิธีการชำระเงิน</h5>
                    <div class="chart-container" style="height: 400px;">
                        <canvas id="chartPayment"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-lg-6 col-md-12 mb-3">
                <div class="card p-3 shadow-sm">
                    <h5 class="mb-2">Chart 5: ยอดขายรายชั่วโมง</h5>
                    <div class="chart-container">
                        <canvas id="chartHourly"></canvas>
                    </div>
                </div>
            </div>
        </div>

    </div>

<script>
// ==========================================================
// JS Data Injection
// ==========================================================
// Utility: pick labels & values
const toXY = (arr, x, y) => ({ labels: arr.map(o => o[x]), values: arr.map(o => parseFloat(o[y])) });

// Chart 1: Daily Sales Trend
const dailySalesData = <?= json_encode($dailySalesData, JSON_UNESCAPED_UNICODE) ?>;
const daily = toXY(dailySalesData, 'date_key', 'net_sales'); 

// Chart 2: Category
const categoryData = <?= json_encode($category, JSON_UNESCAPED_UNICODE) ?>;
const category = toXY(categoryData, 'category', 'net_sales');

// Chart 3: Region
const regionData = <?= json_encode($region, JSON_UNESCAPED_UNICODE) ?>;
const region = toXY(regionData, 'region', 'net_sales');

// Chart 4: Payment
const paymentData = <?= json_encode($payment, JSON_UNESCAPED_UNICODE) ?>;
const payment = toXY(paymentData, 'payment_method', 'net_sales');

// Chart 5: Hourly
const hourlyData = <?= json_encode($hourly, JSON_UNESCAPED_UNICODE) ?>;
const hourly = toXY(hourlyData, 'hour_of_day', 'net_sales');


// ==========================================================
// Chart.js Configuration
// ==========================================================

// Chart 1: Daily Sales Trend (Line Chart)
(() => {
    new Chart(document.getElementById('chartDailySales'), {
        type: 'line',
        data: {
            labels: daily.labels,
            datasets: [{
                label: 'ยอดขายสุทธิ (฿)',
                data: daily.values,
                fill: false,
                borderColor: 'rgb(13, 110, 253)',
                tension: 0.2
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: { beginAtZero: true }
            }
        }
    });
})();


// Chart 2: Sales by Product Category (Doughnut Chart)
(() => {
    new Chart(document.getElementById('chartCategory'), {
        type: 'doughnut',
        data: {
            labels: category.labels,
            datasets: [{
                label: 'ยอดขายสุทธิ (฿)',
                data: category.values,
                backgroundColor: [
                    'rgba(13, 110, 253, 0.7)',  
                    'rgba(255, 99, 132, 0.7)',  
                    'rgba(40, 167, 69, 0.7)',   
                    'rgba(255, 206, 86, 0.7)',  
                    'rgba(153, 102, 255, 0.7)', 
                    'rgba(255, 159, 64, 0.7)'   
                ],
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { position: 'bottom' }
            }
        }
    });
})();

// Chart 3: Sales by Region (Bar Chart - Horizontal)
(() => {
    new Chart(document.getElementById('chartRegion'), {
        type: 'bar',
        data: {
            labels: region.labels,
            datasets: [{
                label: 'ยอดขายสุทธิ (฿)',
                data: region.values,
                backgroundColor: 'rgba(54, 162, 235, 0.8)',
                borderColor: 'rgba(54, 162, 235, 1)',
                borderWidth: 1
            }]
        },
        options: {
            indexAxis: 'y', // ทำให้เป็นแนวนอน
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                x: { beginAtZero: true }
            }
        }
    });
})();

// Chart 4: Sales by Payment Method (Pie Chart)
(() => {
    new Chart(document.getElementById('chartPayment'), {
        type: 'pie',
        data: {
            labels: payment.labels,
            datasets: [{
                label: 'ยอดขายสุทธิ (฿)',
                data: payment.values,
                backgroundColor: [
                    'rgba(40, 167, 69, 0.7)',   
                    'rgba(255, 99, 132, 0.7)',  
                    'rgba(153, 102, 255, 0.7)', 
                    'rgba(255, 206, 86, 0.7)'   
                ],
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { position: 'bottom' }
            }
        }
    });
})();

// Chart 5: Sales by Hour of Day (Bar Chart)
(() => {
    new Chart(document.getElementById('chartHourly'), {
        type: 'bar',
        data: {
            labels: hourly.labels,
            datasets: [{
                label: 'ยอดขายสุทธิ (฿)',
                data: hourly.values,
                backgroundColor: 'rgba(255, 159, 64, 0.7)', 
                borderColor: 'rgba(255, 159, 64, 1)',
                borderWidth: 1
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: { beginAtZero: true }
            }
        }
    });
})();
</script>

</body>
</html>