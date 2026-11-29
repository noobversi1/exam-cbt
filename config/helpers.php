<?php

function e(?string $str): string {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? '';
        if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            http_response_code(403);
            die('Token keamanan tidak valid. Silakan muat ulang halaman.');
        }
    }
}

function require_role(array $allowed_roles): void {
    if (empty($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', $allowed_roles, true)) {
        header('Location: ../index.php');
        exit;
    }
}

function set_flash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array {
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function format_nilai(float $nilai): string {
    return number_format($nilai, 2, ',', '.');
}

function predikat_nilai(float $nilai, float $kkm = 75.0): string {
    if ($nilai < $kkm) return 'D';
    $interval = (100 - $kkm) / 3;
    if ($nilai < $kkm + $interval) return 'C';
    if ($nilai < $kkm + (2 * $interval)) return 'B';
    return 'A';
}

/**
 * Helper Pagination berbasis Query SQL (PDO)
 */
function paginate_query(
    PDO $pdo,
    string $count_sql,
    string $data_sql,
    array $params = [],
    int $per_page = 15,
    string $page_param = 'page'
): array {
    $current_page = max(1, (int)($_GET[$page_param] ?? 1));

    $stmt_count = $pdo->prepare($count_sql);
    $stmt_count->execute($params);
    $total_items = (int)$stmt_count->fetchColumn();

    $total_pages  = max(1, (int)ceil($total_items / $per_page));
    $current_page = min($current_page, $total_pages);
    $offset       = ($current_page - 1) * $per_page;

    $stmt_data = $pdo->prepare("{$data_sql} LIMIT {$per_page} OFFSET {$offset}");
    $stmt_data->execute($params);
    $rows = $stmt_data->fetchAll();

    return [
        'data'         => $rows,
        'total_items'  => $total_items,
        'per_page'     => $per_page,
        'current_page' => $current_page,
        'total_pages'  => $total_pages,
        'offset'       => $offset,
        'page_param'   => $page_param,
    ];
}
