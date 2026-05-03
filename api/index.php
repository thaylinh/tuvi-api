<?php
/**
 * Tử Vi Đẩu Số REST API
 * Routes: /api/calculate  /api/health
 */
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../engine/ZiWeiEngine.php';

$path = trim(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
// Strip base path if running under subdirectory
$path = preg_replace('#^api/?#', '', $path);

$method = $_SERVER['REQUEST_METHOD'];

// ── Router ──────────────────────────────────────────────────────
switch ($path) {

    case '':
    case 'health':
        echo json_encode([
            'status'  => 'ok',
            'service' => 'Tử Vi Đẩu Số API',
            'version' => '1.0.0',
            'time'    => date('c'),
            'endpoints' => [
                'GET /api/calculate?date=YYYY-MM-DD&time=HH:MM&gender=nam|nu&year=YYYY' => 'Lập lá số',
                'GET /api/health'  => 'Health check',
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        break;

    case 'calculate':
        $params = array_merge($_GET, $_POST);
        $date   = preg_replace('/[^0-9\-]/', '', $params['date']   ?? date('Y-m-d'));
        $time   = preg_replace('/[^0-9:]/',  '', $params['time']   ?? '08:00');
        $gender = in_array($params['gender'] ?? 'nam', ['nam','nu','nữ','male','female'], true)
                  ? $params['gender'] : 'nam';
        $gender = in_array($gender, ['nu','nữ','female'], true) ? 'nữ' : 'nam';
        $year   = (int)($params['year'] ?? date('Y'));
        $school = in_array($params['school'] ?? 'trung_chau',
                           ['trung_chau','thu_man','bac_phai'], true)
                  ? $params['school'] : 'trung_chau';

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid date format. Use YYYY-MM-DD.']);
            break;
        }

        try {
            $engine = new ZiWei_Engine();
            $result = $engine->calculate($date, $time, $gender, null, null, $year, $school);

            // ── Tidy output ──
            $palaces_out = [];
            foreach ($result['palaces'] as $p) {
                $palaces_out[] = [
                    'index'     => $p['index'],
                    'chi'       => $p['chi'],
                    'chi_han'   => $p['chi_han'],
                    'can'       => $p['can'],
                    'name'      => $p['name'],
                    'name_han'  => $p['name_han'],
                    'is_menh'   => $p['is_menh'],
                    'is_than'   => $p['is_than'],
                    'stars'     => $p['stars'],
                    'star_meta' => $p['star_meta'],
                    'dai_han'   => $p['dai_han'],
                    'tieu_han'  => $p['tieu_han'],
                ];
            }

            echo json_encode([
                'ok'          => true,
                'input'       => $result['input'],
                'solar_time'  => $result['solar_time_info'],
                'lunar'       => $result['lunar'],
                'solar_term'  => $result['solar_term'],
                'hour_chi'    => $result['hour_chi'],
                'cuc'         => $result['cuc'],
                'yin_yang'    => $result['yin_yang'],
                'direction'   => $result['direction'],
                'menh_cung'   => $result['menh_cung'],
                'than_cung'   => $result['than_cung'],
                'ban_menh'    => $result['ban_menh'],
                'chu_menh'    => $result['chu_menh'],
                'si_hua'      => $result['si_hua'],
                'cach_cuc'    => $result['cach_cuc'],
                'than_menh'   => $result['than_menh'],
                'school'      => $result['school'],
                'year_xem'    => $result['year_xem'],
                'palaces'     => $palaces_out,
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['error' => $e->getMessage()]);
        }
        break;

    default:
        http_response_code(404);
        echo json_encode(['error' => 'Not found', 'path' => $path]);
}
