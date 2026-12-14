<?php
/**
 * 1-Click Cloudflare D1 Database Setup & Health Check Tool
 * Bakery Shop Management System
 */

session_start();
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once(__DIR__ . '/DBConnection.php');

function get_d1_config() {
    $config = [
        'account_id'  => trim((string)(getenv('CF_ACCOUNT_ID') ?: '')),
        'database_id' => trim((string)(getenv('CF_D1_DATABASE_ID') ?: '')),
        'api_token'   => trim((string)(getenv('CF_API_TOKEN') ?: '')),
    ];

    if (isset($_POST['account_id'])) {
        $config['account_id']  = trim((string)$_POST['account_id']);
        $config['database_id'] = trim((string)$_POST['database_id']);
        $posted_token = trim((string)($_POST['api_token'] ?? ''));
        if ($posted_token !== '') {
            $config['api_token'] = $posted_token;
        }
        $_SESSION['custom_d1_config'] = $config;
    } elseif (isset($_SESSION['custom_d1_config'])) {
        $config = $_SESSION['custom_d1_config'];
    }

    return $config;
}

$cfg = get_d1_config();
$action = $_POST['action'] ?? $_GET['action'] ?? '';
$message = '';
$message_type = 'info';

function get_d1_client($cfg, &$err = null) {
    if ($cfg['account_id'] === '' || $cfg['database_id'] === '' || $cfg['api_token'] === '') {
        $err = 'Cloudflare D1 credentials are missing (CF_ACCOUNT_ID, CF_D1_DATABASE_ID, CF_API_TOKEN).';
        return null;
    }
    $client = new D1Connection($cfg['account_id'], $cfg['database_id'], $cfg['api_token']);
    if (!$client->ping()) {
        $err = $client->error ?: 'Failed to connect to Cloudflare D1 API.';
        return null;
    }
    return $client;
}

// Handle Import Action
if ($action === 'import') {
    $sql_file = __DIR__ . '/database/bsms_d1.sql';
    if (!file_exists($sql_file)) {
        $message = "Database dump file not found at: database/bsms_d1.sql";
        $message_type = "danger";
    } else {
        $conn_err = null;
        $d1 = get_d1_client($cfg, $conn_err);
        if (!$d1) {
            $message = "Cannot import. Cloudflare D1 connection failed: " . htmlspecialchars($conn_err);
            $message_type = "danger";
        } else {
            $sql_content = file_get_contents($sql_file);
            $clean_sql = preg_replace('/^\s*--.*$/m', '', $sql_content);
            $batch = $d1->execute_batch($clean_sql);
            if ($batch['success']) {
                $message = "Import completed! Successfully executed {$batch['statements']} SQL statements in Cloudflare D1.";
                $message_type = "success";
            } else {
                $message = "Import failed: " . htmlspecialchars($batch['error']);
                $message_type = "danger";
            }
            $d1->close();
        }
    }
}

// Handle Create Admin Action
if ($action === 'create_admin') {
    $conn_err = null;
    $d1 = get_d1_client($cfg, $conn_err);
    if (!$d1) {
        $message = "Connection failed: " . htmlspecialchars($conn_err);
        $message_type = "danger";
    } else {
        $password = md5('admin123');
        $chk = $d1->query("SELECT user_id FROM user_list WHERE username = 'admin'");
        if ($chk instanceof D1Result && $chk->num_rows > 0) {
            $upd = $d1->query("UPDATE user_list SET `password` = '{$password}', `type` = 1, `status` = 1 WHERE username = 'admin'");
            $message = $upd ? "Admin user password reset to 'admin123' successfully!" : ("Failed to reset admin: " . $d1->error);
            $message_type = $upd ? "success" : "danger";
        } else {
            $ins = $d1->query("INSERT INTO user_list (fullname, username, password, type, status) VALUES ('Administrator', 'admin', '{$password}', 1, 1)");
            if ($ins) {
                $message = "Admin user ('admin' / 'admin123') created successfully!";
                $message_type = "success";
            } else {
                $message = "Failed to create admin user: " . htmlspecialchars($d1->error);
                $message_type = "danger";
            }
        }
        $d1->close();
    }
}

// Run Health Check
$health = [
    'connected' => false,
    'error' => null,
    'engine' => 'Cloudflare D1 (SQLite)',
    'foreign_keys' => 'Unknown',
    'tables' => [],
    'admin_status' => 'Unknown',
];

$test_err = null;
$check_conn = get_d1_client($cfg, $test_err);
if ($check_conn) {
    $health['connected'] = true;

    $fk_res = $check_conn->query("PRAGMA foreign_keys;");
    if ($fk_res instanceof D1Result && $fk_row = $fk_res->fetch_assoc()) {
        $health['foreign_keys'] = (!empty($fk_row['foreign_keys']) && intval($fk_row['foreign_keys']) === 1) ? 'Enabled (ON)' : 'Disabled';
    }

    $req_tables = ['category_list', 'product_list', 'stock_list', 'transaction_items', 'transaction_list', 'user_list'];
    foreach ($req_tables as $tbl) {
        $res = $check_conn->query("SELECT COUNT(*) as cnt FROM `{$tbl}`");
        if ($res instanceof D1Result && $row = $res->fetch_assoc()) {
            $health['tables'][$tbl] = [
                'exists' => true,
                'count' => intval($row['cnt'])
            ];
        } else {
            $health['tables'][$tbl] = [
                'exists' => false,
                'count' => 0
            ];
        }
    }

    $adm_res = $check_conn->query("SELECT user_id, username FROM user_list WHERE username = 'admin' LIMIT 1");
    if ($adm_res instanceof D1Result && $adm_res->num_rows > 0) {
        $health['admin_status'] = 'Found (admin / admin123)';
    } else {
        $health['admin_status'] = 'Missing';
    }

    $check_conn->close();
} else {
    $health['error'] = $test_err;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cloudflare D1 Database Setup & Health Check | Bakery Shop</title>
    <link rel="stylesheet" href="./css/bootstrap.min.css">
    <link rel="stylesheet" href="./Font-Awesome-master/css/all.min.css">
    <style>
        body {
            background: #0f172a;
            color: #e2e8f0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            min-height: 100vh;
        }
        .card {
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 0.75rem;
        }
        .card-header {
            background: #1e293b;
            border-bottom: 1px solid #334155;
        }
        .form-control, .form-select {
            background-color: #0f172a;
            border: 1px solid #334155;
            color: #e2e8f0;
        }
        .form-control:focus {
            background-color: #0f172a;
            border-color: #f97316;
            color: #ffffff;
            box-shadow: 0 0 0 0.25rem rgba(249, 115, 22, 0.25);
        }
        .badge-success { background-color: #10b981; }
        .badge-danger { background-color: #ef4444; }
        .badge-warning { background-color: #f59e0b; color: #000; }
        .badge-info { background-color: #0ea5e9; }
        .table-dark {
            --bs-table-bg: #1e293b;
            --bs-table-border-color: #334155;
        }
        .nav-brand-title {
            font-size: 1.25rem;
            font-weight: 700;
            color: #fb923c;
        }
    </style>
</head>
<body class="py-4">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 pb-2 border-bottom border-secondary">
            <div>
                <span class="nav-brand-title"><i class="fa fa-cloud me-2"></i>Cloudflare D1 & Render Setup Tool</span>
                <p class="text-secondary small mb-0">Bakery Shop Management System</p>
            </div>
            <div class="mt-2 mt-md-0">
                <a href="login.php" class="btn btn-outline-info btn-sm me-2"><i class="fa fa-sign-in-alt me-1"></i> Go to Login</a>
                <a href="index.php" class="btn btn-outline-light btn-sm"><i class="fa fa-home me-1"></i> App Home</a>
            </div>
        </div>

        <?php if (!empty($message)): ?>
        <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show shadow-sm" role="alert">
            <strong><?php echo ($message_type === 'success' ? 'Success:' : 'Notice:'); ?></strong> <?php echo htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-lg-7">
                <div class="card shadow-sm mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center py-3">
                        <h5 class="mb-0 text-light"><i class="fa fa-heartbeat me-2 text-danger"></i>Connection Health Check</h5>
                        <?php if ($health['connected']): ?>
                            <span class="badge badge-success px-3 py-2"><i class="fa fa-check-circle me-1"></i> CONNECTED</span>
                        <?php else: ?>
                            <span class="badge badge-danger px-3 py-2"><i class="fa fa-times-circle me-1"></i> DISCONNECTED</span>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <small class="text-secondary d-block">Cloudflare Account ID</small>
                                <span class="fw-bold font-monospace small"><?php echo htmlspecialchars($cfg['account_id'] ?: 'Not Set'); ?></span>
                            </div>
                            <div class="col-sm-6">
                                <small class="text-secondary d-block">D1 Database ID</small>
                                <span class="fw-bold font-monospace small text-info"><?php echo htmlspecialchars($cfg['database_id'] ?: 'Not Set'); ?></span>
                            </div>
                            <div class="col-sm-6">
                                <small class="text-secondary d-block">Database Engine</small>
                                <span class="fw-bold"><?php echo htmlspecialchars($health['engine']); ?></span>
                            </div>
                            <div class="col-sm-6">
                                <small class="text-secondary d-block">Transport & Foreign Keys</small>
                                <span class="badge badge-info"><i class="fa fa-lock me-1"></i> HTTPS API / FK: <?php echo htmlspecialchars($health['foreign_keys']); ?></span>
                            </div>
                            <?php if (!$health['connected']): ?>
                            <div class="col-12">
                                <div class="alert alert-danger mb-0 py-2 small">
                                    <strong>Connection Error:</strong> <?php echo htmlspecialchars($health['error'] ?? 'Unknown error'); ?>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="card shadow-sm mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center py-3">
                        <h5 class="mb-0 text-light"><i class="fa fa-table me-2 text-primary"></i>Database Tables Verification</h5>
                        <form method="POST" class="d-inline" onsubmit="return confirm('Execute 1-Click Cloudflare D1 database import from database/bsms_d1.sql?');">
                            <input type="hidden" name="action" value="import">
                            <button type="submit" class="btn btn-primary btn-sm px-3" <?php echo !$health['connected'] ? 'disabled' : ''; ?>>
                                <i class="fa fa-file-import me-1"></i> 1-Click Import DB
                            </button>
                        </form>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-dark table-hover mb-0">
                                <thead>
                                    <tr>
                                        <th class="ps-3">Table Name</th>
                                        <th>Status</th>
                                        <th class="text-end pe-3">Rows Count</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($health['tables'])): ?>
                                        <?php foreach ($health['tables'] as $table => $data): ?>
                                        <tr>
                                            <td class="ps-3 fw-bold"><code><?php echo htmlspecialchars($table); ?></code></td>
                                            <td>
                                                <?php if ($data['exists']): ?>
                                                    <span class="badge badge-success"><i class="fa fa-check me-1"></i> Ready</span>
                                                <?php else: ?>
                                                    <span class="badge badge-danger"><i class="fa fa-times me-1"></i> Missing</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end pe-3">
                                                <?php echo $data['exists'] ? number_format($data['count']) : '-'; ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="3" class="text-center py-3 text-secondary">Connect Cloudflare D1 to view table status</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="card-footer d-flex justify-content-between align-items-center py-2 bg-transparent border-secondary">
                        <span class="small text-secondary">Admin User: <strong class="<?php echo $health['admin_status'] !== 'Missing' ? 'text-success' : 'text-warning'; ?>"><?php echo htmlspecialchars($health['admin_status']); ?></strong></span>
                        <?php if ($health['connected'] && $health['admin_status'] === 'Missing'): ?>
                        <form method="POST" class="d-inline">
                            <input type="hidden" name="action" value="create_admin">
                            <button type="submit" class="btn btn-warning btn-sm py-0">Create Admin</button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="card shadow-sm mb-4 border-info">
                    <div class="card-header bg-transparent border-info py-3">
                        <h5 class="mb-0 text-info"><i class="fa fa-key me-2"></i>Default Credentials</h5>
                    </div>
                    <div class="card-body">
                        <p class="small text-secondary mb-2">Once imported, login with default admin credentials:</p>
                        <div class="p-3 rounded bg-black bg-opacity-50 mb-3 border border-secondary">
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-secondary">Username:</span>
                                <strong class="text-light">admin</strong>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span class="text-secondary">Password:</span>
                                <strong class="text-light">admin123</strong>
                            </div>
                        </div>
                        <a href="login.php" class="btn btn-success w-100 py-2 fw-bold shadow-sm">
                            <i class="fa fa-sign-in-alt me-2"></i> Open Application Login
                        </a>
                    </div>
                </div>

                <div class="card shadow-sm">
                    <div class="card-header py-3">
                        <h5 class="mb-0 text-light"><i class="fa fa-sliders-h me-2 text-warning"></i>Cloudflare D1 Parameters</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <div class="mb-2">
                                <label class="form-label small text-secondary mb-1">CF_ACCOUNT_ID</label>
                                <input type="text" name="account_id" class="form-control form-control-sm font-monospace" value="<?php echo htmlspecialchars($cfg['account_id']); ?>" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small text-secondary mb-1">CF_D1_DATABASE_ID</label>
                                <input type="text" name="database_id" class="form-control form-control-sm font-monospace" value="<?php echo htmlspecialchars($cfg['database_id']); ?>" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small text-secondary mb-1">CF_API_TOKEN</label>
                                <input type="password" name="api_token" class="form-control form-control-sm font-monospace" value="" placeholder="<?php echo $cfg['api_token'] !== '' ? 'Token configured (leave blank to keep)' : 'Enter CF_API_TOKEN'; ?>">
                            </div>
                            <button type="submit" class="btn btn-outline-primary btn-sm w-100">
                                <i class="fa fa-sync-alt me-1"></i> Update & Test Connection
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
