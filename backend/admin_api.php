<?php
require_once 'config.php';

header('Content-Type: application/json');
error_reporting(0);
ini_set('display_errors', 0);

$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'login':
            adminLogin($mysqli);
            break;
        case 'dashboard_stats':
            getDashboardStats($mysqli);
            break;
        case 'get_projects':
            getProjects($mysqli);
            break;
        case 'save_project':
            saveProject($mysqli);
            break;
        case 'delete_project':
            deleteProject($mysqli);
            break;
        case 'get_clients':
            getClients($mysqli);
            break;
        case 'save_client':
            saveClient($mysqli);
            break;
        case 'delete_client':
            deleteClient($mysqli);
            break;
        case 'get_rewards':
            getRewards($mysqli);
            break;
        case 'save_reward':
            saveReward($mysqli);
            break;
        case 'delete_reward':
            deleteReward($mysqli);
            break;
        case 'upload_reward_image':
            uploadRewardImage($mysqli);
            break;
        case 'get_project_rewards':
            getProjectRewards($mysqli);
            break;
        case 'save_project_rewards':
            saveProjectRewards($mysqli);
            break;
        case 'get_users':
            getUsers($mysqli);
            break;
        case 'get_codes':
            getCodes($mysqli);
            break;
        case 'add_entry_codes':
            addEntryCodes($mysqli);
            break;
        case 'get_exit_codes':
            getExitCodes($mysqli);
            break;
        case 'add_exit_codes':
            addExitCodes($mysqli);
            break;
        case 'delete_exit_code':
            deleteExitCode($mysqli);
            break;
        case 'list_pdfs':
            listPdfs();
            break;
        case 'get_pdf':
            getPdf();
            break;
        case 'upload_pdf':
            uploadPdf();
            break;
        case 'test_pdf_preview':
            testPdfPreview($mysqli);
            break;
        case 'download_layout':
            downloadLayout();
            break;
        case 'upload_codes':
            uploadCodes($mysqli);
            break;
        default:
            echo json_encode(['error' => 'Action not found']);
            break;
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Error en el servidor',
        'details' => $e->getMessage()
    ]);
}

function safePrepare($mysqli, $sql) {
    $stmt = $mysqli->prepare($sql);
    if (!$stmt) {
        throw new Exception("Error en SQL: " . $mysqli->error . " | Query: " . trim($sql));
    }
    return $stmt;
}

function listPdfs() {
    $dir = __DIR__ . '/qpn/';
    $files = [];
    if (is_dir($dir)) {
        foreach (scandir($dir) as $file) {
            if (pathinfo($file, PATHINFO_EXTENSION) === 'pdf') {
                $files[] = $file;
            }
        }
    }
    sort($files);
    echo json_encode($files);
}

function getPdf() {
    $file = basename($_GET['file'] ?? '');
    $path = __DIR__ . '/qpn/' . $file;
    if (empty($file) || !file_exists($path)) {
        http_response_code(404);
        echo json_encode(['error' => 'PDF not found']);
        exit;
    }
    header('Content-Type: application/pdf');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

function uploadPdf() {
    if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(['error' => 'No se recibió ningún archivo PDF válido.']);
        return;
    }

    $origName = basename($_FILES['file']['name'] ?? '');
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if ($ext !== 'pdf') {
        http_response_code(400);
        echo json_encode(['error' => 'Solo se permiten archivos con extensión .pdf']);
        return;
    }

    // Verificar firma básica %PDF-
    $tmpFile = $_FILES['file']['tmp_name'];
    $headerBytes = @file_get_contents($tmpFile, false, null, 0, 5);
    if ($headerBytes !== '%PDF-') {
        http_response_code(400);
        echo json_encode(['error' => 'El archivo seleccionado no es un documento PDF válido.']);
        return;
    }

    // Limpiar caracteres riesgosos conservando espacios, guiones, paréntesis y letras/números
    $safeName = preg_replace('/[^A-Za-z0-9 _\-\.\(\)\$\+áéíóúÁÉÍÓÚñÑ]/u', '_', $origName);
    $safeName = trim($safeName);
    if ($safeName === '' || $safeName === '.pdf') {
        $safeName = 'plantilla_' . date('Ymd_His') . '.pdf';
    }

    $qpnDir = __DIR__ . '/qpn/';
    if (!is_dir($qpnDir)) {
        @mkdir($qpnDir, 0755, true);
    }

    $targetPath = $qpnDir . $safeName;
    if (!move_uploaded_file($tmpFile, $targetPath)) {
        // Fallback para pruebas locales/CLI donde move_uploaded_file devuelve false
        if (!@copy($tmpFile, $targetPath)) {
            http_response_code(500);
            echo json_encode(['error' => 'No se pudo guardar el archivo PDF en el servidor.']);
            return;
        }
    }
    @chmod($targetPath, 0644);

    // Verificar compatibilidad con FPDI (PDF 1.5+ cross-reference streams). Si falla, normalizar a PDF 1.4 con Ghostscript.
    $libPath = '/home/customer/www/prestaprenda.qrewards.com.mx/public_html/restAPI/application/libraries/';
    if (file_exists($libPath . 'fpdf181/fpdf.php') && file_exists($libPath . 'fpdi2/src/autoload.php')) {
        require_once($libPath . 'fpdf181/fpdf.php');
        require_once($libPath . 'fpdi2/src/autoload.php');
        try {
            $testPdf = new \setasign\Fpdi\Fpdi();
            $testPdf->setSourceFile($targetPath);
            $testPdf->importPage(1);
        } catch (Throwable $fpdiErr) {
            if (is_executable('/bin/gs')) {
                $convertedTmp = sys_get_temp_dir() . '/gs_norm_' . uniqid() . '.pdf';
                $gsCmd = '/bin/gs -sDEVICE=pdfwrite -dCompatibilityLevel=1.4 -dNOPAUSE -dQUIET -dBATCH -sOutputFile='
                       . escapeshellarg($convertedTmp) . ' ' . escapeshellarg($targetPath) . ' 2>&1';
                @exec($gsCmd, $gsOut, $gsCode);
                if ($gsCode === 0 && file_exists($convertedTmp) && filesize($convertedTmp) > 100) {
                    @copy($convertedTmp, $targetPath);
                    @chmod($targetPath, 0644);
                }
                @unlink($convertedTmp);
            }
        }
    }

    // Sincronizar también con restAPI/qpn de WhatsApp
    $waQpnDir = '/home/customer/www/prestaprenda.qrewards.com.mx/public_html/restAPI/qpn/';
    if (is_dir($waQpnDir)) {
        @copy($targetPath, $waQpnDir . $safeName);
        @chmod($waQpnDir . $safeName, 0644);
    }

    echo json_encode([
        'success' => true,
        'fileName' => $safeName
    ]);
}

function setPreviewTextColor($pdf, $colorHex) {
    if ($colorHex === null || $colorHex === '') {
        $pdf->SetTextColor(0, 0, 0);
        return;
    }
    $colorStr = trim((string)$colorHex);
    if (ctype_digit($colorStr) && strlen($colorStr) <= 3 && (int)$colorStr <= 255) {
        $gray = (int)$colorStr;
        $pdf->SetTextColor($gray, $gray, $gray);
        return;
    }
    $colorHex = ltrim($colorStr, '#');
    if (strlen($colorHex) === 6) {
        $pdf->SetTextColor(
            hexdec(substr($colorHex, 0, 2)),
            hexdec(substr($colorHex, 2, 2)),
            hexdec(substr($colorHex, 4, 2))
        );
    } elseif (strlen($colorHex) === 3) {
        $pdf->SetTextColor(
            hexdec(str_repeat(substr($colorHex, 0, 1), 2)),
            hexdec(str_repeat(substr($colorHex, 1, 1), 2)),
            hexdec(str_repeat(substr($colorHex, 2, 1), 2))
        );
    } else {
        $pdf->SetTextColor(0, 0, 0);
    }
}

function testPdfPreview($mysqli) {
    $data = getDecryptedInput();
    $nombrePdf = basename(trim((string)($data['nombrePdf'] ?? '')));
    if (empty($nombrePdf)) {
        echo json_encode(['error' => 'Selecciona primero una plantilla PDF para generar la prueba.']);
        return;
    }

    $templatePath = __DIR__ . '/qpn/' . $nombrePdf;
    if (!file_exists($templatePath)) {
        $altPath = '/home/customer/www/prestaprenda.qrewards.com.mx/public_html/restAPI/qpn/' . $nombrePdf;
        if (file_exists($altPath)) {
            $templatePath = $altPath;
        } else {
            echo json_encode(['error' => 'No se encontró la plantilla PDF en el servidor: ' . $nombrePdf]);
            return;
        }
    }

    $libPath = '/home/customer/www/prestaprenda.qrewards.com.mx/public_html/restAPI/application/libraries/';
    require_once($libPath . 'fpdf181/fpdf.php');
    require_once($libPath . 'fpdi2/src/autoload.php');

    // Buscar un ejemplo real de tblCodigoSalida (SIN quemarlo ni modificarlo) solo para respetar longitud/formato real si existe; si no, usar códigos DEMO
    $sampleCodes = [
        'CodigoSalida'  => 'PRUEBA1234567890',
        'CodigoSalida2' => 'PRUEBA2345678901',
        'CodigoSalida3' => 'PRUEBA3456789012',
        'CodigoSalida4' => 'PRUEBA4567890123'
    ];
    $idProyecto = (int)($data['idProyecto'] ?? 0);
    $idRecompensa = (int)($data['idRecompensa'] ?? 0);
    if ($idProyecto > 0 || $idRecompensa > 0) {
        $conds = [];
        if ($idProyecto > 0) $conds[] = "idProyecto = " . $idProyecto;
        if ($idRecompensa > 0) $conds[] = "idRecompensa = " . $idRecompensa;
        $resSample = $mysqli->query("SELECT CodigoSalida, CodigoSalida2, CodigoSalida3, CodigoSalida4 FROM tblCodigoSalida WHERE " . implode(' AND ', $conds) . " ORDER BY idCodigoSalida DESC LIMIT 1");
        if ($resSample && ($rowS = $resSample->fetch_assoc())) {
            for ($k = 1; $k <= 4; $k++) {
                $col = 'CodigoSalida' . ($k === 1 ? '' : $k);
                if (!empty($rowS[$col])) {
                    $dec = trim((string)decryptDB($rowS[$col]));
                    if ($dec !== '') {
                        // Enmascarar últimos 4 caracteres con 'TEST' o mostrar formato equivalente sin exponer/quemar inventario si se desea, o usar muestra de igual longitud
                        $len = strlen($dec);
                        $sampleCodes[$col] = $len > 6 ? (substr($dec, 0, $len - 4) . 'TEST') : ('TEST' . str_repeat('0', max(2, $len - 4)));
                    }
                }
            }
        }
    }

    // Permitir también códigos de prueba personalizados desde el frontend si el usuario los escribió
    for ($k = 1; $k <= 4; $k++) {
        $customKey = 'sampleCode' . $k;
        $col = 'CodigoSalida' . ($k === 1 ? '' : $k);
        if (!empty($data[$customKey]) && trim((string)$data[$customKey]) !== '') {
            $sampleCodes[$col] = trim((string)$data[$customKey]);
        }
    }

    $pdf = new \setasign\Fpdi\Fpdi();
    $pdf->SetAutoPageBreak(false);
    $totalSourcePages = $pdf->setSourceFile($templatePath);
    $tplIdx = $pdf->importPage(1);
    $size = $pdf->getTemplateSize($tplIdx);
    $orient = !empty($size['orientation']) ? $size['orientation'] : ($size['width'] > $size['height'] ? 'L' : 'P');
    $pdf->AddPage($orient, array($size['width'], $size['height']));
    $pdf->useTemplate($tplIdx);

    setPreviewTextColor($pdf, $data['colorTexto'] ?? '#000000');

    $numCodigos = (int)($data['numeroCodigos'] ?? 1);
    if ($numCodigos < 1) $numCodigos = 1;
    if ($numCodigos > 4) $numCodigos = 4;

    $fuenteTexto = !empty($data['fuenteTexto']) ? (float)$data['fuenteTexto'] : 12;
    $ejeX = ($data['ejeX'] !== '' && isset($data['ejeX'])) ? (float)$data['ejeX'] : 50;
    $ejeY = ($data['ejeY'] !== '' && isset($data['ejeY'])) ? (float)$data['ejeY'] : 50;

    $esQr = (!empty($data['esQr']) && (int)$data['esQr'] === 1);
    $tamanoQr = (!empty($data['tamanoQr']) && (int)$data['tamanoQr'] > 0) ? (int)$data['tamanoQr'] : 35;

    if ($esQr) {
        if (!class_exists('QRcode')) {
            $localQrLib = __DIR__ . '/library/phpqrcode/qrlib.php';
            $serverQrLib = '/home/customer/www/prestaprenda.qrewards.com.mx/public_html/back/library/phpqrcode/qrlib.php';
            if (file_exists($localQrLib)) require_once $localQrLib;
            elseif (file_exists($serverQrLib)) require_once $serverQrLib;
        }
        $tmpQrFile = sys_get_temp_dir() . '/qr_prev_' . uniqid() . '.png';
        if (class_exists('QRcode')) {
            \QRcode::png($sampleCodes['CodigoSalida'], $tmpQrFile, 'H', 6, 2);
            if (file_exists($tmpQrFile)) {
                $qrX = ($data['ejeXQr'] !== '' && isset($data['ejeXQr'])) ? (float)$data['ejeXQr'] : $ejeX;
                $qrY = ($data['ejeYQr'] !== '' && isset($data['ejeYQr'])) ? (float)$data['ejeYQr'] : $ejeY;
                $pdf->Image($tmpQrFile, $qrX, $qrY, $tamanoQr, $tamanoQr);
                @unlink($tmpQrFile);
            }
        }
    } else {
        $pdf->SetFont('Arial', 'B', $fuenteTexto);
        $pdf->SetXY($ejeX, $ejeY);
        $pdf->Write(10, $sampleCodes['CodigoSalida']);
    }

    if ($numCodigos >= 2) {
        $pdf->SetFont('Arial', 'B', $fuenteTexto);
        $x2 = ($data['ejeX2'] !== '' && isset($data['ejeX2'])) ? (float)$data['ejeX2'] : 50;
        $y2 = ($data['ejeY2'] !== '' && isset($data['ejeY2'])) ? (float)$data['ejeY2'] : 50;
        $pdf->SetXY($x2, $y2);
        $pdf->Write(10, $sampleCodes['CodigoSalida2']);
    }

    if ($numCodigos >= 3) {
        $pdf->SetFont('Arial', 'B', $fuenteTexto);
        $x3 = ($data['ejeX3'] !== '' && isset($data['ejeX3'])) ? (float)$data['ejeX3'] : 50;
        $y3 = ($data['ejeY3'] !== '' && isset($data['ejeY3'])) ? (float)$data['ejeY3'] : 50;
        $pdf->SetXY($x3, $y3);
        $pdf->Write(10, $sampleCodes['CodigoSalida3']);
    }

    if ($numCodigos >= 4) {
        $pdf->SetFont('Arial', 'B', $fuenteTexto);
        $x4 = ($data['ejeX4'] !== '' && isset($data['ejeX4'])) ? (float)$data['ejeX4'] : 50;
        $y4 = ($data['ejeY4'] !== '' && isset($data['ejeY4'])) ? (float)$data['ejeY4'] : 50;
        $pdf->SetXY($x4, $y4);
        $pdf->Write(10, $sampleCodes['CodigoSalida4']);
    }

    if (!empty($data['montoVariable']) && (int)$data['montoVariable'] === 1) {
        $montoImprimir = !empty($data['MontoRecarga']) ? $data['MontoRecarga'] : '200.00';
        if (isset($data['ejeXMonto']) && $data['ejeXMonto'] !== '' && isset($data['ejeYMonto']) && $data['ejeYMonto'] !== '') {
            $fontSizeMonto = !empty($data['fuenteTextoMonto']) ? (float)$data['fuenteTextoMonto'] : $fuenteTexto;
            $pdf->SetFont('Arial', 'B', $fontSizeMonto);
            setPreviewTextColor($pdf, $data['colorTextoMonto'] ?? $data['colorTexto'] ?? '#000000');
            $pdf->SetXY((float)$data['ejeXMonto'], (float)$data['ejeYMonto']);
            $montoFormateado = is_numeric($montoImprimir) ? ('$' . number_format((float)$montoImprimir, 2)) : $montoImprimir;
            $pdf->Write(10, $montoFormateado);
        }
    }

    $maxPages = (!empty($data['numeroPaginas']) && (int)$data['numeroPaginas'] > 1)
                ? min((int)$data['numeroPaginas'], $totalSourcePages)
                : $totalSourcePages;
    if ($totalSourcePages > 1 && $maxPages > 1) {
        for ($pageNo = 2; $pageNo <= $maxPages; $pageNo++) {
            $nextTpl = $pdf->importPage($pageNo);
            $nextSize = $pdf->getTemplateSize($nextTpl);
            $nextOrient = !empty($nextSize['orientation']) ? $nextSize['orientation'] : ($nextSize['width'] > $nextSize['height'] ? 'L' : 'P');
            $pdf->AddPage($nextOrient, array($nextSize['width'], $nextSize['height']));
            $pdf->useTemplate($nextTpl);
        }
    }

    $rawPdf = $pdf->Output('S');
    echo json_encode([
        'success' => true,
        'fileName' => 'Prueba_' . preg_replace('/[^A-Za-z0-9_\-\.]/', '_', $nombrePdf),
        'pages' => $pdf->PageNo(),
        'pdfBase64' => base64_encode($rawPdf)
    ]);
}

function adminLogin($mysqli) {
    $data = getDecryptedInput();
    $user = $data['username'] ?? '';
    $pass = $data['password'] ?? '';

    if ($user === 'admin' && $pass === 'quantum2026') {
        echo json_encode([
            'id' => 1,
            'name' => 'Administrador Quantum',
            'token' => 'fake-jwt-token',
            'role' => 'SUPERADMIN'
        ]);
    } else {
        http_response_code(401);
        echo json_encode(['error' => 'Invalid credentials']);
    }
}

function getDashboardStats($mysqli) {
    $startDate = $_GET['start_date'] ?? '';
    $endDate = $_GET['end_date'] ?? '';

    $where = " WHERE 1 ";
    if (!empty($startDate)) {
        $where .= " AND FechaRegistro >= '" . $mysqli->real_escape_string($startDate) . " 00:00:00'";
    }
    if (!empty($endDate)) {
        $where .= " AND FechaRegistro <= '" . $mysqli->real_escape_string($endDate) . " 23:59:59'";
    }

    $totalRedemptions = $mysqli->query("SELECT COUNT(*) FROM tblRegistro" . $where)->fetch_row()[0];

    $chartData = [];
    $chartRes = $mysqli->query("SELECT DATE(FechaRegistro) as fecha, COUNT(*) as total FROM tblRegistro" . $where . " GROUP BY DATE(FechaRegistro) ORDER BY fecha ASC LIMIT 30");
    if ($chartRes) {
        while ($row = $chartRes->fetch_assoc()) {
            $chartData[] = $row;
        }
    }

    $stats = [
        'totalRedemptions' => $totalRedemptions,
        'availableCodes' => $mysqli->query("SELECT COUNT(*) FROM tblCodigoEntrada WHERE Activo = 1")->fetch_row()[0],
        'activeProjects' => $mysqli->query("SELECT COUNT(*) FROM tblProyecto WHERE Activo = 1")->fetch_row()[0],
        'totalUsers' => $mysqli->query("SELECT COUNT(*) FROM tblUsuario")->fetch_row()[0],
        'chart' => $chartData
    ];
    echo json_encode($stats);
}

function getProjects($mysqli) {
    $res = $mysqli->query("SELECT * FROM tblProyecto ORDER BY idProyecto DESC");
    $data = [];
    while($row = $res->fetch_assoc()) $data[] = $row;
    echo json_encode($data);
}

function saveProject($mysqli) {
    $data = getDecryptedInput();
    $id = isset($data['idProyecto']) ? (int)$data['idProyecto'] : 0;

    // Sincronizar plantilla PDF con restAPI de WhatsApp si existe en qpn/
    if (!empty($data['nombrePdf'])) {
        $srcPdf = __DIR__ . '/qpn/' . basename($data['nombrePdf']);
        $dstDir = '/home/customer/www/prestaprenda.qrewards.com.mx/public_html/restAPI/qpn/';
        if (file_exists($srcPdf) && is_dir($dstDir)) {
            @copy($srcPdf, $dstDir . basename($data['nombrePdf']));
        }
    }

    $multiRecompensa = (int)($data['multiRecompensa'] ?? 0);
    $urlExternaInput = isset($data['urlExterna']) ? trim((string)$data['urlExterna']) : '';
    $idCliente = (!empty($data['idCliente']) && (int)$data['idCliente'] > 0) ? (int)$data['idCliente'] : null;
    $idRecompensa = (!empty($data['idRecompensa']) && (int)$data['idRecompensa'] > 0) ? (int)$data['idRecompensa'] : null;

    $fields = [
        'idCliente' => $idCliente,
        'idRecompensa' => $idRecompensa,
        'Proyecto' => $data['Proyecto'] ?? '',
        'multiRecompensa' => $multiRecompensa,
        'urlExterna' => $urlExternaInput !== '' ? $urlExternaInput : null,
        'nombrePdf' => $data['nombrePdf'] ?? null,
        'ejeX' => $data['ejeX'] ?? null,
        'ejeY' => $data['ejeY'] ?? null,
        'ejeX2' => $data['ejeX2'] ?? null,
        'ejeY2' => $data['ejeY2'] ?? null,
        'ejeX3' => $data['ejeX3'] ?? null,
        'ejeY3' => $data['ejeY3'] ?? null,
        'ejeX4' => $data['ejeX4'] ?? null,
        'ejeY4' => $data['ejeY4'] ?? null,
        'ejeXMonto' => $data['ejeXMonto'] ?? null,
        'ejeYMonto' => $data['ejeYMonto'] ?? null,
        'montoVariable' => (string)((int)($data['montoVariable'] ?? 0)),
        'fuenteTexto' => $data['fuenteTexto'] ?? null,
        'colorTexto' => $data['colorTexto'] ?? null,
        'fuenteTextoMonto' => $data['fuenteTextoMonto'] ?? null,
        'colorTextoMonto' => $data['colorTextoMonto'] ?? null,
        'MontoRecarga' => $data['MontoRecarga'] ?? null,
        'numeroPaginas' => isset($data['numeroPaginas']) ? (int)$data['numeroPaginas'] : 1,
        'numeroCodigos' => isset($data['numeroCodigos']) ? (int)$data['numeroCodigos'] : 1,
        'numeroParticipaciones' => isset($data['numeroParticipaciones']) ? (int)$data['numeroParticipaciones'] : 1,
        'FechaInicio' => !empty($data['FechaInicio']) ? $data['FechaInicio'] : null,
        'FechaFin' => !empty($data['FechaFin']) ? $data['FechaFin'] : null,
        'Activo' => !empty($data['Activo']) ? 1 : 0,
        'esQr' => !empty($data['esQr']) ? 1 : 0,
        'tamanoQr' => isset($data['tamanoQr']) ? (int)$data['tamanoQr'] : 35,
        'ejeXQr' => ($data['ejeXQr'] !== '' && isset($data['ejeXQr'])) ? $data['ejeXQr'] : null,
        'ejeYQr' => ($data['ejeYQr'] !== '' && isset($data['ejeYQr'])) ? $data['ejeYQr'] : null
    ];

    if ($id > 0) {
        // Update
        $sql = "UPDATE tblProyecto SET 
                idCliente = ?, idRecompensa = ?, Proyecto = ?, multiRecompensa = ?, urlExterna = ?, nombrePdf = ?, 
                ejeX = ?, ejeY = ?, ejeX2 = ?, ejeY2 = ?, ejeX3 = ?, ejeY3 = ?, ejeX4 = ?, ejeY4 = ?, 
                ejeXMonto = ?, ejeYMonto = ?, montoVariable = ?, fuenteTexto = ?, colorTexto = ?, 
                fuenteTextoMonto = ?, colorTextoMonto = ?, MontoRecarga = ?, numeroPaginas = ?, 
                numeroCodigos = ?, numeroParticipaciones = ?, FechaInicio = ?, FechaFin = ?, Activo = ?,
                esQr = ?, tamanoQr = ?, ejeXQr = ?, ejeYQr = ?
                WHERE idProyecto = ?";
        $stmt = safePrepare($mysqli, $sql);
        $stmt->bind_param(
            "iisissssssssssssssssssiiissiiissi",
            $fields['idCliente'], $fields['idRecompensa'],
            $fields['Proyecto'], $fields['multiRecompensa'], $fields['urlExterna'], $fields['nombrePdf'],
            $fields['ejeX'], $fields['ejeY'], $fields['ejeX2'], $fields['ejeY2'], $fields['ejeX3'], $fields['ejeY3'], $fields['ejeX4'], $fields['ejeY4'],
            $fields['ejeXMonto'], $fields['ejeYMonto'], $fields['montoVariable'], $fields['fuenteTexto'], $fields['colorTexto'],
            $fields['fuenteTextoMonto'], $fields['colorTextoMonto'], $fields['MontoRecarga'], $fields['numeroPaginas'],
            $fields['numeroCodigos'], $fields['numeroParticipaciones'], $fields['FechaInicio'], $fields['FechaFin'], $fields['Activo'],
            $fields['esQr'], $fields['tamanoQr'], $fields['ejeXQr'], $fields['ejeYQr'],
            $id
        );
        $stmt->execute();
        if (!empty($fields['urlExterna'])) {
            $mysqli->query("UPDATE tblCodigoEntrada SET esUrlExterna = 1 WHERE idProyecto = " . (int)$id);
        } elseif ($fields['multiRecompensa'] === 0) {
            // Solo desactiva esUrlExterna si se quitó explícitamente la urlExterna
            $mysqli->query("UPDATE tblCodigoEntrada SET esUrlExterna = 0 WHERE idProyecto = " . (int)$id);
        }
        echo json_encode(['success' => true, 'idProyecto' => $id]);
    } else {
        // Insert
        $sql = "INSERT INTO tblProyecto (
                    idCliente, idRecompensa, Proyecto, multiRecompensa, urlExterna, nombrePdf, 
                    ejeX, ejeY, ejeX2, ejeY2, ejeX3, ejeY3, ejeX4, ejeY4, 
                    ejeXMonto, ejeYMonto, montoVariable, fuenteTexto, colorTexto, 
                    fuenteTextoMonto, colorTextoMonto, MontoRecarga, numeroPaginas, 
                    numeroCodigos, numeroParticipaciones, FechaInicio, FechaFin, Activo,
                    esQr, tamanoQr, ejeXQr, ejeYQr
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = safePrepare($mysqli, $sql);
        $stmt->bind_param(
            "iisissssssssssssssssssiiissiiiss",
            $fields['idCliente'], $fields['idRecompensa'],
            $fields['Proyecto'], $fields['multiRecompensa'], $fields['urlExterna'], $fields['nombrePdf'],
            $fields['ejeX'], $fields['ejeY'], $fields['ejeX2'], $fields['ejeY2'], $fields['ejeX3'], $fields['ejeY3'], $fields['ejeX4'], $fields['ejeY4'],
            $fields['ejeXMonto'], $fields['ejeYMonto'], $fields['montoVariable'], $fields['fuenteTexto'], $fields['colorTexto'],
            $fields['fuenteTextoMonto'], $fields['colorTextoMonto'], $fields['MontoRecarga'], $fields['numeroPaginas'],
            $fields['numeroCodigos'], $fields['numeroParticipaciones'], $fields['FechaInicio'], $fields['FechaFin'], $fields['Activo'],
            $fields['esQr'], $fields['tamanoQr'], $fields['ejeXQr'], $fields['ejeYQr']
        );
        $stmt->execute();
        echo json_encode(['success' => true, 'idProyecto' => $mysqli->insert_id]);
    }
}

function deleteProject($mysqli) {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) throw new Exception("ID inválido");

    // Opcional: Eliminar sus relaciones
    $mysqli->query("DELETE FROM tblRecompensaProyecto WHERE idProyecto = $id");

    $stmt = safePrepare($mysqli, "DELETE FROM tblProyecto WHERE idProyecto = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    echo json_encode(['success' => true]);
}

function getRewards($mysqli) {
    $res = $mysqli->query("SELECT idRecompensa, Recompensa as Nombre, Monto, NumeroCodigos, TA, CodigoRecarga, Mensaje, CuponExterno, Activo, imagenUrl FROM tblRecompensa ORDER BY idRecompensa DESC");
    $data = [];
    while($row = $res->fetch_assoc()) $data[] = $row;
    echo json_encode($data);
}

function saveReward($mysqli) {
    $data = getDecryptedInput();
    $id = isset($data['idRecompensa']) ? (int)$data['idRecompensa'] : 0;

    $fields = [
        'Nombre'        => $data['Nombre'] ?? '',
        'Monto'         => $data['Monto'] ?? '0.00',
        'NumeroCodigos' => (int)($data['NumeroCodigos'] ?? 0),
        'TA'            => (int)($data['TA'] ?? 0),
        'CodigoRecarga' => $data['CodigoRecarga'] ?? null,
        'Mensaje'       => $data['Mensaje'] ?? '',
        'CuponExterno'  => (int)($data['CuponExterno'] ?? 0),
        'Activo'        => (int)($data['Activo'] ?? 1),
        'imagenUrl'     => $data['imagenUrl'] ?? null
    ];

    if ($id > 0) {
        $stmt = safePrepare($mysqli, "UPDATE tblRecompensa SET Recompensa = ?, Monto = ?, NumeroCodigos = ?, TA = ?, CodigoRecarga = ?, Mensaje = ?, CuponExterno = ?, Activo = ?, imagenUrl = ? WHERE idRecompensa = ?");
        $stmt->bind_param("ssiissiiisi", $fields['Nombre'], $fields['Monto'], $fields['NumeroCodigos'], $fields['TA'], $fields['CodigoRecarga'], $fields['Mensaje'], $fields['CuponExterno'], $fields['Activo'], $fields['imagenUrl'], $id);
        $stmt->execute();
        echo json_encode(['success' => true, 'idRecompensa' => $id]);
    } else {
        $stmt = safePrepare($mysqli, "INSERT INTO tblRecompensa (Recompensa, Monto, NumeroCodigos, TA, CodigoRecarga, Mensaje, CuponExterno, Activo, imagenUrl) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssiissiiis", $fields['Nombre'], $fields['Monto'], $fields['NumeroCodigos'], $fields['TA'], $fields['CodigoRecarga'], $fields['Mensaje'], $fields['CuponExterno'], $fields['Activo'], $fields['imagenUrl']);
        $stmt->execute();
        echo json_encode(['success' => true, 'idRecompensa' => $mysqli->insert_id]);
    }
}

function uploadRewardImage($mysqli) {
    header('Content-Type: application/json');
    if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['error' => 'No se recibió ningún archivo o hubo un error.']);
        return;
    }

    $file = $_FILES['image'];
    $allowed = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mime, $allowed)) {
        echo json_encode(['error' => 'Tipo de archivo no permitido.']);
        return;
    }
    if ($file['size'] > 2 * 1024 * 1024) {
        echo json_encode(['error' => 'La imagen supera los 2 MB.']);
        return;
    }

    $ext = 'jpg';
    switch ($mime) {
        case 'image/jpeg': $ext = 'jpg'; break;
        case 'image/png':  $ext = 'png'; break;
        case 'image/webp': $ext = 'webp'; break;
        case 'image/gif':  $ext = 'gif'; break;
    }

    $uploadDir = __DIR__ . '/img_recompensas/';
    if (!is_dir($uploadDir)) @mkdir($uploadDir, 0755, true);

    $filename = 'reward_' . time() . '_' . mt_rand(1000, 9999) . '.' . $ext;
    $destPath = $uploadDir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destPath) && !@copy($file['tmp_name'], $destPath)) {
        echo json_encode(['error' => 'No se pudo guardar el archivo.']);
        return;
    }
    @chmod($destPath, 0644);

    $proto  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'qrewards.com.mx';
    $script = dirname($_SERVER['SCRIPT_NAME'] ?? '/corporativo/backend/admin_api.php');
    $url    = $proto . '://' . $host . $script . '/img_recompensas/' . $filename;

    echo json_encode(['success' => true, 'url' => $url]);
}

function getClients($mysqli) {
    $res = $mysqli->query("SELECT c.idCliente, c.Cliente, c.Activo, COUNT(p.idProyecto) as totalProyectos FROM tblCliente c LEFT JOIN tblProyecto p ON c.idCliente = p.idCliente GROUP BY c.idCliente ORDER BY c.idCliente DESC");
    $data = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $row['totalProyectos'] = (int)$row['totalProyectos'];
            $row['Activo'] = (int)$row['Activo'];
            $row['idCliente'] = (int)$row['idCliente'];
            $data[] = $row;
        }
    }
    echo json_encode($data);
}

function saveClient($mysqli) {
    $data = getDecryptedInput();
    $id = isset($data['idCliente']) ? (int)$data['idCliente'] : 0;

    $fields = [
        'Cliente' => $data['Cliente'] ?? '',
        'Activo'  => (int)($data['Activo'] ?? 1)
    ];

    if ($id > 0) {
        $stmt = safePrepare($mysqli, "UPDATE tblCliente SET Cliente = ?, Activo = ? WHERE idCliente = ?");
        $stmt->bind_param("sii", $fields['Cliente'], $fields['Activo'], $id);
        $stmt->execute();
        echo json_encode(['success' => true, 'idCliente' => $id]);
    } else {
        $stmt = safePrepare($mysqli, "INSERT INTO tblCliente (Cliente, Activo) VALUES (?, ?)");
        $stmt->bind_param("si", $fields['Cliente'], $fields['Activo']);
        $stmt->execute();
        echo json_encode(['success' => true, 'idCliente' => $mysqli->insert_id]);
    }
}

function deleteClient($mysqli) {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) throw new Exception("ID inválido");

    $mysqli->query("UPDATE tblProyecto SET idCliente = NULL WHERE idCliente = $id");

    $stmt = safePrepare($mysqli, "DELETE FROM tblCliente WHERE idCliente = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    echo json_encode(['success' => true]);
}

function deleteReward($mysqli) {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) throw new Exception("ID inválido");

    $mysqli->query("DELETE FROM tblRecompensaProyecto WHERE idRecompensa = $id");

    $stmt = safePrepare($mysqli, "DELETE FROM tblRecompensa WHERE idRecompensa = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    echo json_encode(['success' => true]);
}

function getProjectRewards($mysqli) {
    $idProyecto = (int)($_GET['idProyecto'] ?? 0);
    if ($idProyecto <= 0) throw new Exception("Proyecto ID requerido");

    $stmt = safePrepare($mysqli, "
        SELECT rp.*, r.Recompensa as Nombre 
        FROM tblRecompensaProyecto rp 
        JOIN tblRecompensa r ON rp.idRecompensa = r.idRecompensa 
        WHERE rp.idProyecto = ?
    ");
    $stmt->bind_param("i", $idProyecto);
    $stmt->execute();
    $res = $stmt->get_result();
    $data = [];
    while($row = $res->fetch_assoc()) {
        $data[] = $row;
    }
    echo json_encode($data);
}

function saveProjectRewards($mysqli) {
    $data = getDecryptedInput();
    $idProyecto = (int)($data['idProyecto'] ?? 0);
    if ($idProyecto <= 0) throw new Exception("Proyecto ID inválido");

    // Iniciar transacción
    $mysqli->begin_transaction();

    // Eliminar las relaciones previas
    $mysqli->query("DELETE FROM tblRecompensaProyecto WHERE idProyecto = $idProyecto");

    $dstQpnDir = '/home/customer/www/prestaprenda.qrewards.com.mx/public_html/restAPI/qpn/';
    $rewards = $data['rewards'] ?? [];
    foreach ($rewards as $r) {
        $idRecompensa = (int)$r['idRecompensa'];
        $activo = (int)($r['Activo'] ?? 1);
        $numCodigos = (int)($r['numeroCodigos'] ?? 1);
        $nombrePdf = $r['nombrePdf'] ?? null;
        if (!empty($nombrePdf)) {
            $srcPdf = __DIR__ . '/qpn/' . basename($nombrePdf);
            if (file_exists($srcPdf) && is_dir($dstQpnDir)) {
                @copy($srcPdf, $dstQpnDir . basename($nombrePdf));
            }
        }
        $ejeX = $r['ejeX'] ?? null;
        $ejeY = $r['ejeY'] ?? null;
        $ejeX2 = $r['ejeX2'] ?? null;
        $ejeY2 = $r['ejeY2'] ?? null;
        $ejeX3 = $r['ejeX3'] ?? null;
        $ejeY3 = $r['ejeY3'] ?? null;
        $ejeX4 = $r['ejeX4'] ?? null;
        $ejeY4 = $r['ejeY4'] ?? null;
        $ejeXMonto = $r['ejeXMonto'] ?? null;
        $ejeYMonto = $r['ejeYMonto'] ?? null;
        $montoVariable = (int)($r['montoVariable'] ?? 0);
        $fuenteTexto = (int)($r['fuenteTexto'] ?? 12);
        $colorTexto = $r['colorTexto'] ?? null;
        $colorTextoMonto = $r['colorTextoMonto'] ?? null;
        $fuenteTextoMonto = (int)($r['fuenteTextoMonto'] ?? 12);
        $montoRecarga = $r['MontoRecarga'] ?? null;
        $numeroPaginas = (int)($r['numeroPaginas'] ?? 1);
        $esQr = (int)($r['esQr'] ?? 0);
        $tamanoQr = (int)($r['tamanoQr'] ?? 35);
        $ejeXQr = $r['ejeXQr'] ?? null;
        $ejeYQr = $r['ejeYQr'] ?? null;

        $sql = "INSERT INTO tblRecompensaProyecto (
                    idProyecto, idRecompensa, Activo, numeroCodigos, nombrePdf, 
                    ejeX, ejeY, ejeX2, ejeY2, ejeX3, ejeY3, ejeX4, ejeY4, 
                    ejeXMonto, ejeYMonto, montoVariable, fuenteTexto, colorTexto, 
                    colorTextoMonto, fuenteTextoMonto, MontoRecarga, numeroPaginas,
                    esQr, tamanoQr, ejeXQr, ejeYQr
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = safePrepare($mysqli, $sql);
        $stmt->bind_param(
            "iiiisssssssssssisssisiiiss",
            $idProyecto, $idRecompensa, $activo, $numCodigos, $nombrePdf,
            $ejeX, $ejeY, $ejeX2, $ejeY2, $ejeX3, $ejeY3, $ejeX4, $ejeY4,
            $ejeXMonto, $ejeYMonto, $montoVariable, $fuenteTexto, $colorTexto,
            $colorTextoMonto, $fuenteTextoMonto, $montoRecarga, $numeroPaginas,
            $esQr, $tamanoQr, $ejeXQr, $ejeYQr
        );
        $stmt->execute();
    }

    $mysqli->commit();
    echo json_encode(['success' => true]);
}

function getUsers($mysqli) {
    $res = $mysqli->query("SELECT * FROM tblUsuario ORDER BY idUsuario DESC");
    $data = [];
    while($row = $res->fetch_assoc()) $data[] = $row;
    echo json_encode($data);
}

function getCodes($mysqli) {
    $idProyecto = (int)($_GET['idProyecto'] ?? 0);
    $where = $idProyecto > 0 ? " WHERE idProyecto = $idProyecto " : "";
    $res = $mysqli->query("SELECT * FROM tblCodigoEntrada" . $where . " ORDER BY idCodigoEntrada DESC LIMIT 1000");
    $data = [];
    if ($res) {
        while($row = $res->fetch_assoc()) $data[] = $row;
    }
    echo json_encode($data);
}

function resolveProjectDefaultsForCodes($mysqli, $idProj, &$projCache) {
    if (!isset($projCache[$idProj])) {
        $resP = $mysqli->query("SELECT multiRecompensa, urlExterna, idRecompensa FROM tblProyecto WHERE idProyecto = " . (int)$idProj);
        $rowP = $resP ? $resP->fetch_assoc() : null;
        $esUrl = ($rowP && (!empty(trim((string)($rowP['urlExterna'] ?? ''))) || (int)($rowP['multiRecompensa'] ?? 0) === 1)) ? 1 : 0;
        $defRec = ($rowP && !empty($rowP['idRecompensa'])) ? (int)$rowP['idRecompensa'] : 0;
        if ($defRec === 0 && $rowP && (int)($rowP['multiRecompensa'] ?? 0) === 1) {
            $resRP = $mysqli->query("SELECT idRecompensa FROM tblRecompensaProyecto WHERE idProyecto = " . (int)$idProj . " AND Activo = 1 LIMIT 1");
            $rowRP = $resRP ? $resRP->fetch_assoc() : null;
            if ($rowRP) $defRec = (int)$rowRP['idRecompensa'];
        }
        $projCache[$idProj] = ['esUrlExterna' => $esUrl, 'idRecompensa' => $defRec];
    }
    return $projCache[$idProj];
}

function addEntryCodes($mysqli) {
    $data = getDecryptedInput();
    $idProyecto = (int)($data['idProyecto'] ?? 0);
    $idRecompensa = (int)($data['idRecompensa'] ?? 0);
    $codes = $data['codes'] ?? [];

    if ($idProyecto <= 0 || empty($codes)) {
        echo json_encode(['error' => 'Selecciona un proyecto e ingresa al menos un código.']);
        return;
    }

    $projCache = [];
    $defaults = resolveProjectDefaultsForCodes($mysqli, $idProyecto, $projCache);
    if ($idRecompensa <= 0) {
        $idRecompensa = $defaults['idRecompensa'];
    }
    $esUrlExt = $defaults['esUrlExterna'];

    // Evitar duplicar códigos que ya existan en tblCodigoEntrada para ese proyecto
    $existing = [];
    $resEx = $mysqli->query("SELECT CodigoEntrada FROM tblCodigoEntrada WHERE idProyecto = " . $idProyecto);
    if ($resEx) {
        while ($rEx = $resEx->fetch_assoc()) {
            $existing[strtoupper(trim((string)$rEx['CodigoEntrada']))] = true;
        }
    }

    $count = 0;
    $errors = 0;
    $stmt = safePrepare($mysqli, "INSERT INTO tblCodigoEntrada (CodigoEntrada, idProyecto, idRecompensa, Activo, esUrlExterna) VALUES (?, ?, ?, 1, ?)");

    foreach ($codes as $rawCode) {
        $code = trim((string)(is_array($rawCode) ? ($rawCode[0] ?? '') : $rawCode));
        if ($code === '' || in_array(strtolower($code), ['codigo', 'codigoentrada', 'código'], true)) {
            continue;
        }
        $upper = strtoupper($code);
        if (isset($existing[$upper])) {
            $errors++;
            continue;
        }
        $stmt->bind_param("siii", $code, $idProyecto, $idRecompensa, $esUrlExt);
        if ($stmt->execute() && $mysqli->affected_rows > 0) {
            $existing[$upper] = true;
            $count++;
        } else {
            $errors++;
        }
    }

    echo json_encode(['success' => true, 'imported' => $count, 'errors' => $errors]);
}

function downloadLayout() {
    $type = $_GET['type'] ?? 'entrada';
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="layout_' . $type . '.csv"');
    
    $output = fopen('php://output', 'w');
    if ($type === 'entrada') {
        fputcsv($output, ['Codigo', 'idProyecto', 'idRecompensa']);
        fputcsv($output, ['EJEMPLO123', '1', '1']);
    } else {
        fputcsv($output, ['CodigoSalida', 'idProyecto', 'idRecompensa']);
        fputcsv($output, ['CUPON999', '1', '1']);
    }
    fclose($output);
    exit;
}

function uploadCodes($mysqli) {
    if (!isset($_FILES['file'])) {
        echo json_encode(['error' => 'No file uploaded']);
        return;
    }

    $type = $_POST['type'] ?? $_GET['type'] ?? 'entrada';
    $defaultProj = (int)($_POST['idProyecto'] ?? $_GET['idProyecto'] ?? 0);
    $defaultRec  = (int)($_POST['idRecompensa'] ?? $_GET['idRecompensa'] ?? 0);

    $file = $_FILES['file']['tmp_name'];
    $rawContent = @file_get_contents($file);
    if ($rawContent === false) {
        echo json_encode(['error' => 'No se pudo leer el archivo CSV']);
        return;
    }
    // Quitar BOM UTF-8 y normalizar saltos de línea (Mac \r, Windows \r\n, Unix \n)
    $rawContent = preg_replace('/^\xEF\xBB\xBF/', '', $rawContent);
    $rawContent = str_replace(["\r\n", "\r"], "\n", $rawContent);
    $lines = explode("\n", $rawContent);

    $count = 0;
    $errors = 0;
    $projCache = [];
    $existingByProj = [];
    $lineIdx = 0;

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '') continue;

        // Soportar separador coma o punto y coma (Excel en español suele exportar con ';')
        $delim = (strpos($line, ';') !== false && strpos($line, ',') === false) ? ';' : ',';
        $data = str_getcsv($line, $delim);
        $lineIdx++;

        $firstCol = trim((string)($data[0] ?? ''));
        if ($firstCol === '') continue;

        // Si la primera fila es encabezado ("Codigo", "CodigoEntrada", "CodigoSalida"), saltarla; si es un código real, procesarla!
        if ($lineIdx === 1 && in_array(strtolower($firstCol), ['codigo', 'código', 'codigoentrada', 'codigosalida', 'code'], true)) {
            continue;
        }

        $code = $firstCol;
        $idProj = (isset($data[1]) && trim((string)$data[1]) !== '' && is_numeric(trim((string)$data[1])))
                  ? (int)trim((string)$data[1])
                  : $defaultProj;
        $idRec  = (isset($data[2]) && trim((string)$data[2]) !== '' && is_numeric(trim((string)$data[2])))
                  ? (int)trim((string)$data[2])
                  : $defaultRec;

        if ($idProj <= 0) {
            $errors++;
            continue;
        }

        $defaults = resolveProjectDefaultsForCodes($mysqli, $idProj, $projCache);
        if ($idRec <= 0) {
            $idRec = $defaults['idRecompensa'];
        }

        if ($type === 'entrada') {
            if (!isset($existingByProj[$idProj])) {
                $existingByProj[$idProj] = [];
                $resEx = $mysqli->query("SELECT CodigoEntrada FROM tblCodigoEntrada WHERE idProyecto = " . $idProj);
                if ($resEx) {
                    while ($rEx = $resEx->fetch_assoc()) {
                        $existingByProj[$idProj][strtoupper(trim((string)$rEx['CodigoEntrada']))] = true;
                    }
                }
            }
            $upper = strtoupper($code);
            if (isset($existingByProj[$idProj][$upper])) {
                $errors++;
                continue;
            }
            $esUrlExt = (isset($data[3]) && trim((string)$data[3]) !== '') ? (int)$data[3] : $defaults['esUrlExterna'];
            $stmt = $mysqli->prepare("INSERT INTO tblCodigoEntrada (CodigoEntrada, idProyecto, idRecompensa, Activo, esUrlExterna) VALUES (?, ?, ?, 1, ?)");
            $stmt->bind_param("siii", $code, $idProj, $idRec, $esUrlExt);
            if ($stmt->execute() && $mysqli->affected_rows > 0) {
                $existingByProj[$idProj][$upper] = true;
                $count++;
            } else {
                $errors++;
            }
        } else {
            $encryptedCode = encryptDB($code);
            $stmt = $mysqli->prepare("INSERT INTO tblCodigoSalida (CodigoSalida, idProyecto, idRecompensa, Activo) VALUES (?, ?, ?, 1)");
            $stmt->bind_param("sii", $encryptedCode, $idProj, $idRec);
            if ($stmt->execute() && $mysqli->affected_rows > 0) {
                $count++;
            } else {
                $errors++;
            }
        }
    }

    echo json_encode(['success' => true, 'imported' => $count, 'errors' => $errors]);
}

function getExitCodes($mysqli) {
    $idRecompensa = (int)($_GET['idRecompensa'] ?? 0);
    $idProyecto = (int)($_GET['idProyecto'] ?? 0);
    if ($idRecompensa <= 0) throw new Exception("ID Recompensa requerido");

    $sql = "SELECT * FROM tblCodigoSalida WHERE idRecompensa = ? ";
    if ($idProyecto > 0) {
        $sql .= " AND idProyecto = ? ";
    }
    $sql .= " ORDER BY idCodigoSalida DESC LIMIT 1000";

    $stmt = safePrepare($mysqli, $sql);
    if ($idProyecto > 0) {
        $stmt->bind_param("ii", $idRecompensa, $idProyecto);
    } else {
        $stmt->bind_param("i", $idRecompensa);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $data = [];
    while ($row = $res->fetch_assoc()) {
        for ($i = 1; $i <= 8; $i++) {
            $colName = "CodigoSalida" . ($i === 1 ? "" : $i);
            if (isset($row[$colName])) {
                $row[$colName] = decryptDB($row[$colName]);
            }
        }
        $data[] = $row;
    }
    echo json_encode($data);
}

function addExitCodes($mysqli) {
    $data = getDecryptedInput();
    $idRecompensa = (int)($data['idRecompensa'] ?? 0);
    $idProyecto = (int)($data['idProyecto'] ?? 0);
    $codes = $data['codes'] ?? []; // Array de arrays

    if ($idRecompensa <= 0 || $idProyecto <= 0 || empty($codes)) {
        throw new Exception("Parámetros requeridos inválidos");
    }

    $count = 0;
    $errors = 0;

    foreach ($codes as $row) {
        if (empty($row)) continue;
        
        $vals = [];
        for ($i = 0; $i < 8; $i++) {
            $val = isset($row[$i]) ? trim($row[$i]) : null;
            $vals[] = $val ? encryptDB($val) : null;
        }

        $stmt = safePrepare($mysqli, "INSERT IGNORE INTO tblCodigoSalida (
            idProyecto, idRecompensa, CodigoSalida, CodigoSalida2, CodigoSalida3,
            CodigoSalida4, CodigoSalida5, CodigoSalida6, CodigoSalida7, CodigoSalida8, Activo
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");

        $stmt->bind_param(
            "iissssssss",
            $idProyecto, $idRecompensa,
            $vals[0], $vals[1], $vals[2], $vals[3],
            $vals[4], $vals[5], $vals[6], $vals[7]
        );

        if ($stmt->execute() && $mysqli->affected_rows > 0) {
            $count++;
        } else {
            $errors++;
        }
    }

    echo json_encode(['success' => true, 'imported' => $count, 'errors' => $errors]);
}

function deleteExitCode($mysqli) {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) throw new Exception("ID inválido");
    $stmt = safePrepare($mysqli, "DELETE FROM tblCodigoSalida WHERE idCodigoSalida = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    echo json_encode(['success' => true]);
}
?>
