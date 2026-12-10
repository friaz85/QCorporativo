<?php
header('Content-Type: application/json');
error_reporting(0);
ini_set('display_errors', 0);

require_once 'config.php';

function writeLog($msg) {
    $file = 'debug_log.txt';
    $timestamp = date('Y-m-d H:i:s');
    @file_put_contents($file, "[$timestamp] $msg\n", FILE_APPEND);
}

$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'validate':
            validateCode($mysqli);
            break;
        case 'validateToken':
            validateToken($mysqli);
            break;
        case 'getTelefonia':
            getTelefonia($mysqli);
            break;
        case 'recharge':
            processRecharge($mysqli);
            break;
        case 'selectReward':
            selectReward($mysqli);
            break;
        case 'markDownloaded':
            markDownloaded($mysqli);
            break;
        case 'download_coupon':
            downloadCoupon();
            break;
        default:
            echo json_encode(['error' => 'Invalid action']);
            break;
    }
} catch (Throwable $e) {
    writeLog("EXCEPCION: " . $e->getMessage() . " en " . $e->getFile() . ":" . $e->getLine());
    echo json_encode([
        'error' => 'Excepción en el servidor',
        'details' => $e->getMessage() . (isset($mysqli) ? ' | SQL Error: ' . $mysqli->error : ''),
        'file' => basename($e->getFile()),
        'line' => $e->getLine()
    ]);
}

function verifyRecaptcha($token) {
    if (empty($token)) return false;
    
    $secret = '6Leil88sAAAAACyDg96_CR7mTZGHiYQG_C7ToydA';
    $url = 'https://www.google.com/recaptcha/api/siteverify';
    $data = [
        'secret' => $secret,
        'response' => $token
    ];

    $options = [
        'http' => [
            'header'  => "Content-type: application/x-www-form-urlencoded\r\n",
            'method'  => 'POST',
            'content' => http_build_query($data)
        ]
    ];
    $context  = stream_context_create($options);
    $response = file_get_contents($url, false, $context);
    
    if ($response === false) {
        throw new Exception("Error al conectar con los servidores de Google reCAPTCHA.");
    }

    $result = json_decode($response, true);
    if (!($result['success'] ?? false)) {
        $errorCodes = isset($result['error-codes']) ? implode(', ', $result['error-codes']) : 'Desconocido';
        throw new Exception("reCAPTCHA Error: " . $errorCodes);
    }

    return true;
}

function safePrepare($mysqli, $sql) {
    $stmt = $mysqli->prepare($sql);
    if (!$stmt) {
        throw new Exception("Error en SQL: " . $mysqli->error . " | Query: " . trim(preg_replace('/\s+/', ' ', $sql)));
    }
    return $stmt;
}

function validateCode($mysqli) {
    $data = getDecryptedInput();
    $email = $data['email'] ?? '';
    $code = $data['code'] ?? '';
    $recaptchaToken = $data['captcha'] ?? '';

    if (empty($code) || empty($email)) {
        echo json_encode(['error' => 'Código y correo requeridos']);
        return;
    }

    verifyRecaptcha($recaptchaToken);

    $stmt = safePrepare($mysqli, "
        SELECT ce.*, p.*, ce.Activo as codigoActivo
        FROM tblCodigoEntrada ce 
        JOIN tblProyecto p ON ce.idProyecto = p.idProyecto 
        WHERE ce.CodigoEntrada = ?
    ");

    $stmt->bind_param("s", $code);
    $stmt->execute();
    $codigo = $stmt->get_result()->fetch_assoc();

    if (!$codigo) {
        echo json_encode(['error' => 'Código no encontrado']);
        return;
    }

    // --- VALIDACIONES DE VIGENCIA DE PROYECTO ---
    $today = date('Y-m-d');
    if (!empty($codigo['FechaInicio']) && $codigo['FechaInicio'] !== '0000-00-00') {
        if ($today < $codigo['FechaInicio']) {
            echo json_encode(['error' => 'La promoción aún no ha iniciado.']);
            return;
        }
    }
    if (!empty($codigo['FechaFin']) && $codigo['FechaFin'] !== '0000-00-00') {
        if ($today > $codigo['FechaFin']) {
            echo json_encode(['error' => 'La promoción ha finalizado (vencida).']);
            return;
        }
    }

    // --- VALIDACIÓN DE PARTICIPACIONES POR CORREO ---
    $limit = 0;
    if (isset($codigo['numeroParticipaciones']) && $codigo['numeroParticipaciones'] > 0) {
        $limit = (int)$codigo['numeroParticipaciones'];
    } elseif (isset($codigo['numeroCodigos']) && $codigo['numeroCodigos'] > 0) {
        $limit = (int)$codigo['numeroCodigos'];
    }

    if ($limit > 0) {
        $stmtCount = safePrepare($mysqli, "
            SELECT COUNT(*) as total 
            FROM tblRegistro r 
            JOIN tblUsuario u ON r.idUsuario = u.idUsuario 
            WHERE u.Correo = ? AND r.idProyecto = ? AND r.Activo = 0
        ");
        $stmtCount->bind_param("si", $email, $codigo['idProyecto']);
        $stmtCount->execute();
        $countRes = $stmtCount->get_result()->fetch_assoc();
        $participations = (int)($countRes['total'] ?? 0);
        
        if ($participations >= $limit) {
            echo json_encode(['error' => 'Tu correo ha alcanzado el límite máximo de participaciones para esta promoción.']);
            return;
        }
    }

    // Escenario: Ya utilizado (Activo = 0)
    if ($codigo['codigoActivo'] == 0) {
        $stmtReg = safePrepare($mysqli, "
            SELECT r.idRegistro, r.ArchivoRecompensa, r.FechaDescarga, u.Correo
            FROM tblRegistro r
            JOIN tblUsuario u ON r.idUsuario = u.idUsuario
            WHERE r.idCodigoEntrada = ?
            ORDER BY r.idRegistro DESC LIMIT 1
        ");
        $stmtReg->bind_param("i", $codigo['idCodigoEntrada']);
        $stmtReg->execute();
        $reg = $stmtReg->get_result()->fetch_assoc();

        if ($reg && strtolower(trim($reg['Correo'])) === strtolower(trim($email))) {
            // El correo ingresado es el mismo que realizó el canje
            if (empty($reg['FechaDescarga'])) {
                // No se ha descargado el cupón todavía -> Permite ver/descargar cupón
                echo json_encode([
                    'success' => true,
                    'status' => 'ALREADY_REDEEMED',
                    'pdfUrl' => $reg['ArchivoRecompensa'],
                    'idRegistro' => (int)$reg['idRegistro'],
                    'message' => 'Este código ya fue utilizado, pero aún no has descargado tu cupón.'
                ]);
                return;
            }
        }

        // Si ya se descargó el cupón o si el correo no es el mismo que lo utilizó
        echo json_encode(['error' => 'Este código de entrada ya ha sido utilizado.']);
        return;
    }

    // Escenario: Nuevo Canje (Activo = 1)
    
    // CASO 1: Multirecompensa (El usuario elige)
    if ($codigo['multiRecompensa'] == 1) {
        $stmtRewards = safePrepare($mysqli, "
            SELECT r.idRecompensa, r.Recompensa, r.TA 
            FROM tblRecompensa r 
            JOIN tblRecompensaProyecto rp ON r.idRecompensa = rp.idRecompensa 
            WHERE rp.idProyecto = ? AND rp.Activo = 1
        ");
        $stmtRewards->bind_param("i", $codigo['idProyecto']);
        $stmtRewards->execute();
        $resRewards = $stmtRewards->get_result();
        $rewards = [];
        while($row = $resRewards->fetch_assoc()) $rewards[] = $row;

        echo json_encode([
            'success' => true,
            'status' => 'MULTI_REWARD',
            'rewards' => $rewards,
            'idProyecto' => $codigo['idProyecto']
        ]);
        return;
    }

    // CASO 2: Recompensa Directa (Ya viene asignada en tblCodigoEntrada)
    if ($codigo['multiRecompensa'] == 2) {
        $idRecompensa = $codigo['idRecompensa'];
        $idCS = $codigo['idCodigoSalida'] ?? 0; // Se asume que este campo existe o se agregará
        
        $stmtRec = safePrepare($mysqli, "SELECT TA, Recompensa FROM tblRecompensa WHERE idRecompensa = ?");
        $stmtRec->bind_param("i", $idRecompensa);
        $stmtRec->execute();
        $recompensa = $stmtRec->get_result()->fetch_assoc();

        if ($recompensa['TA'] == 1) {
            echo json_encode([
                'success' => true,
                'status' => 'REQUIRE_TELEPHONY',
                'idProyecto' => $codigo['idProyecto'],
                'idRecompensa' => $idRecompensa
            ]);
        } else {
            $result = finalizeRedemption($mysqli, $codigo, $email, $idRecompensa, $idCS);
            echo json_encode($result);
        }
        return;
    }

    // CASO 0: Individual (Sistema asigna idCodigoSalida)
    if ($codigo['multiRecompensa'] == 0) {
        $idRecompensa = $codigo['idRecompensa'];
        $stmtRec = safePrepare($mysqli, "SELECT TA, Recompensa FROM tblRecompensa WHERE idRecompensa = ?");
        $stmtRec->bind_param("i", $idRecompensa);
        $stmtRec->execute();
        $recompensa = $stmtRec->get_result()->fetch_assoc();

        if ($recompensa['TA'] == 1) {
            echo json_encode([
                'success' => true,
                'status' => 'REQUIRE_TELEPHONY',
                'idProyecto' => $codigo['idProyecto'],
                'idRecompensa' => $idRecompensa
            ]);
        } else {
            $result = finalizeRedemption($mysqli, $codigo, $email, $idRecompensa);
            echo json_encode($result);
        }
    }
}

function validateToken($mysqli) {
    $data = getDecryptedInput();
    $token = trim((string)($data['token'] ?? ($_GET['token'] ?? '')));

    if (empty($token)) {
        echo json_encode(['error' => 'El enlace no es válido.']);
        return;
    }

    $stmt = safePrepare($mysqli, "
        SELECT r.idRegistro, r.idUsuario, r.idCodigoEntrada, r.idCodigoSalida, r.idProyecto,
               r.ArchivoRecompensa, r.Estatus, r.Activo as regActivo, r.FechaDescarga,
               p.Proyecto, p.multiRecompensa, p.idRecompensa as projRecompensa
        FROM tblRegistro r
        JOIN tblProyecto p ON r.idProyecto = p.idProyecto
        WHERE r.Token = ?
        LIMIT 1
    ");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $reg = $stmt->get_result()->fetch_assoc();

    if (!$reg) {
        echo json_encode(['error' => 'El enlace no es válido o no existe.']);
        return;
    }

    // Si ya fue procesado / canjeado: en modo Token (?t=), una vez generado/descargado el cupón el link queda desactivado igual que en corcholatascorp
    $alreadyRedeemed = ((int)$reg['Estatus'] !== 0 || (int)$reg['idCodigoSalida'] > 0 || !empty($reg['ArchivoRecompensa']));
    if ($alreadyRedeemed) {
        echo json_encode([
            'error' => 'El cupón digital YA HA SIDO DESCARGADO previamente por lo que ESTE LINK HA QUEDADO DESACTIVADO.',
            'alreadyUsed' => true
        ]);
        return;
    }

    // Si el proyecto es Multirecompensa (o tiene recompensas asociadas en tblRecompensaProyecto)
    $stmtRewards = safePrepare($mysqli, "
        SELECT r.idRecompensa, r.Recompensa, r.TA
        FROM tblRecompensa r
        JOIN tblRecompensaProyecto rp ON r.idRecompensa = rp.idRecompensa
        WHERE rp.idProyecto = ? AND rp.Activo = 1
    ");
    $stmtRewards->bind_param("i", $reg['idProyecto']);
    $stmtRewards->execute();
    $resRewards = $stmtRewards->get_result();
    $rewards = [];
    while ($row = $resRewards->fetch_assoc()) {
        $rewards[] = $row;
    }

    if (!empty($rewards)) {
        echo json_encode([
            'success' => true,
            'status' => 'MULTI_REWARD',
            'rewards' => $rewards,
            'idProyecto' => (int)$reg['idProyecto'],
            'idRegistro' => (int)$reg['idRegistro']
        ]);
        return;
    }

    // Si no tiene multirecompensa pero es de Tiempo Aire directo por Token
    $idRec = (int)($reg['projRecompensa'] ?? 0);
    if ($idRec > 0) {
        $stmtRec = safePrepare($mysqli, "SELECT TA, Recompensa FROM tblRecompensa WHERE idRecompensa = ?");
        $stmtRec->bind_param("i", $idRec);
        $stmtRec->execute();
        $recRow = $stmtRec->get_result()->fetch_assoc();
        if ($recRow && (int)$recRow['TA'] === 1) {
            echo json_encode([
                'success' => true,
                'status' => 'REQUIRE_TELEPHONY',
                'idProyecto' => (int)$reg['idProyecto'],
                'idRecompensa' => $idRec,
                'idRegistro' => (int)$reg['idRegistro']
            ]);
            return;
        }
    }

    echo json_encode(['error' => 'Este proyecto aún no tiene recompensas configuradas.']);
}

function finalizeTokenRedemption($mysqli, $regProyecto, $idRecompensa) {
    $date = date('Y-m-d H:i:s');
    $idRegistro = (int)$regProyecto['idRegistro'];
    $idProyecto = (int)$regProyecto['idProyecto'];

    $stmtCS = safePrepare($mysqli, "SELECT * FROM tblCodigoSalida WHERE idProyecto = ? AND idRecompensa = ? AND Activo = 1 LIMIT 1");
    $stmtCS->bind_param("ii", $idProyecto, $idRecompensa);
    $stmtCS->execute();
    $codigoSalida = $stmtCS->get_result()->fetch_assoc();

    if (!$codigoSalida) {
        // Fallback: buscar solo por idRecompensa si los códigos se cargaron sin proyecto específico
        $stmtCS2 = safePrepare($mysqli, "SELECT * FROM tblCodigoSalida WHERE idRecompensa = ? AND Activo = 1 LIMIT 1");
        $stmtCS2->bind_param("i", $idRecompensa);
        $stmtCS2->execute();
        $codigoSalida = $stmtCS2->get_result()->fetch_assoc();
    }

    if (!$codigoSalida) {
        return ['error' => 'Por el momento esta recompensa se encuentra agotada (sin stock). Por favor elige otra opción.'];
    }

    for ($j = 1; $j <= 8; $j++) {
        $colName = "CodigoSalida" . ($j === 1 ? "" : $j);
        if (isset($codigoSalida[$colName])) {
            $codigoSalida[$colName] = decryptDB($codigoSalida[$colName]);
        }
    }
    $idCS = (int)$codigoSalida['idCodigoSalida'];

    // Sobrescribir configuración de PDF desde tblRecompensaProyecto si existe
    $stmtRP = safePrepare($mysqli, "
        SELECT nombrePdf, ejeX, ejeY, fuenteTexto, colorTexto, numeroPaginas,
               numeroCodigos, MontoRecarga, ejeX2, ejeY2, ejeX3, ejeY3, ejeX4, ejeY4,
               ejeXMonto, ejeYMonto, montoVariable, colorTextoMonto, fuenteTextoMonto,
               esQr, tamanoQr, ejeXQr, ejeYQr
        FROM tblRecompensaProyecto
        WHERE idProyecto = ? AND idRecompensa = ?
        LIMIT 1
    ");
    $stmtRP->bind_param("ii", $idProyecto, $idRecompensa);
    $stmtRP->execute();
    $rpConfig = $stmtRP->get_result()->fetch_assoc();
    if ($rpConfig) {
        foreach ($rpConfig as $key => $val) {
            if ($val !== null && $val !== '') {
                $regProyecto[$key] = $val;
            }
        }
    }

    writeLog("Generando PDF por Token para Proyecto: $idProyecto, Recompensa: $idRecompensa, Registro: $idRegistro");
    $pdfUrl = generateCouponPDF($regProyecto, $codigoSalida);
    writeLog("PDF por Token Generado: $pdfUrl");

    // Quemar código de salida y marcar registro como canjeado (Estatus = 5)
    $stmtUpdateCS = safePrepare($mysqli, "UPDATE tblCodigoSalida SET Activo = 0, FechaAsignado = ? WHERE idCodigoSalida = ?");
    $stmtUpdateCS->bind_param("si", $date, $idCS);
    $stmtUpdateCS->execute();

    $stmtUpdateReg = safePrepare($mysqli, "UPDATE tblRegistro SET idCodigoSalida = ?, ArchivoRecompensa = ?, Estatus = 5, Activo = 0, FechaDescarga = ? WHERE idRegistro = ?");
    $stmtUpdateReg->bind_param("issi", $idCS, $pdfUrl, $date, $idRegistro);
    $stmtUpdateReg->execute();

    return [
        'success' => true,
        'status' => 'SUCCESS',
        'pdfUrl' => $pdfUrl,
        'idRegistro' => $idRegistro,
        'message' => '¡Felicidades! Tu cupón ha sido generado.'
    ];
}

function selectReward($mysqli) {
    $data = getDecryptedInput();
    $email = $data['email'] ?? '';
    $code = $data['code'] ?? '';
    $token = trim((string)($data['token'] ?? ''));
    $idRecompensa = (int)($data['idRecompensa'] ?? 0);

    // Flujo por Token (WhatsApp urlExterna)
    if (!empty($token)) {
        $stmtTok = safePrepare($mysqli, "
            SELECT p.*, r.idRegistro, r.idUsuario, r.idCodigoEntrada, r.idCodigoSalida,
                   r.ArchivoRecompensa, r.Estatus
            FROM tblRegistro r
            JOIN tblProyecto p ON r.idProyecto = p.idProyecto
            WHERE r.Token = ?
            LIMIT 1
        ");
        $stmtTok->bind_param("s", $token);
        $stmtTok->execute();
        $regProyecto = $stmtTok->get_result()->fetch_assoc();

        if (!$regProyecto || (int)$regProyecto['Estatus'] !== 0 || (int)$regProyecto['idCodigoSalida'] > 0 || !empty($regProyecto['ArchivoRecompensa'])) {
            echo json_encode(['error' => 'Esta recompensa ya fue canjeada o el enlace no es válido.']);
            return;
        }

        $stmtRec = safePrepare($mysqli, "SELECT TA, Recompensa FROM tblRecompensa WHERE idRecompensa = ?");
        $stmtRec->bind_param("i", $idRecompensa);
        $stmtRec->execute();
        $recompensa = $stmtRec->get_result()->fetch_assoc();

        if (!$recompensa) {
            echo json_encode(['error' => 'Recompensa no encontrada']);
            return;
        }

        if ((int)$recompensa['TA'] === 1) {
            echo json_encode([
                'success' => true,
                'status' => 'REQUIRE_TELEPHONY',
                'idProyecto' => (int)$regProyecto['idProyecto'],
                'idRecompensa' => $idRecompensa,
                'idRegistro' => (int)$regProyecto['idRegistro']
            ]);
        } else {
            $result = finalizeTokenRedemption($mysqli, $regProyecto, $idRecompensa);
            echo json_encode($result);
        }
        return;
    }

    $stmt = safePrepare($mysqli, "SELECT ce.*, p.*, ce.Activo as codigoActivo FROM tblCodigoEntrada ce JOIN tblProyecto p ON ce.idProyecto = p.idProyecto WHERE ce.CodigoEntrada = ?");
    $stmt->bind_param("s", $code);
    $stmt->execute();
    $codigo = $stmt->get_result()->fetch_assoc();

    if (!$codigo || $codigo['codigoActivo'] == 0) {
        echo json_encode(['error' => 'Operación no válida']);
        return;
    }

    $stmtRec = safePrepare($mysqli, "SELECT TA, Recompensa FROM tblRecompensa WHERE idRecompensa = ?");
    $stmtRec->bind_param("i", $idRecompensa);
    $stmtRec->execute();
    $recompensa = $stmtRec->get_result()->fetch_assoc();

    if ($recompensa['TA'] == 1) {
        echo json_encode([
            'success' => true,
            'status' => 'REQUIRE_TELEPHONY',
            'idProyecto' => $codigo['idProyecto'],
            'idRecompensa' => $idRecompensa
        ]);
    } else {
        $result = finalizeRedemption($mysqli, $codigo, $email, $idRecompensa);
        echo json_encode($result);
    }
}

function finalizeRedemption($mysqli, $codigo, $email, $idRecompensa, $preAssignedCS = 0) {
    writeLog("Iniciando finalizeRedemption para $email, Recompensa: $idRecompensa");
    $date = date('Y-m-d H:i:s');
    
    // 1. Usuario
    $stmtUser = safePrepare($mysqli, "SELECT idUsuario FROM tblUsuario WHERE Correo = ?");
    $stmtUser->bind_param("s", $email);
    $stmtUser->execute();
    $usuario = $stmtUser->get_result()->fetch_assoc();
    
    if ($usuario) {
        $idUsuario = $usuario['idUsuario'];
    } else {
        $stmtInsertUser = safePrepare($mysqli, "INSERT INTO tblUsuario (Correo, Nombre, Activo, FechaRegistro) VALUES (?, '', 1, ?)");
        $stmtInsertUser->bind_param("ss", $email, $date);
        $stmtInsertUser->execute();
        $idUsuario = $mysqli->insert_id;
    }

    // 2. Obtener Código de Salida (Solo si NO es Tiempo Aire)
    $stmtCheckTA = safePrepare($mysqli, "SELECT TA FROM tblRecompensa WHERE idRecompensa = ?");
    $stmtCheckTA->bind_param("i", $idRecompensa);
    $stmtCheckTA->execute();
    $recData = $stmtCheckTA->get_result()->fetch_assoc();
    $isTA = ($recData['TA'] == 1);

    $idCS = 0;
    $valCS = 'N/A';
    $pdfUrl = '';

    if (!$isTA) {
        if ($preAssignedCS > 0) {
            $idCS = $preAssignedCS;
            $stmtCS = safePrepare($mysqli, "SELECT * FROM tblCodigoSalida WHERE idCodigoSalida = ?");
            $stmtCS->bind_param("i", $idCS);
            $stmtCS->execute();
            $resCS = $stmtCS->get_result()->fetch_assoc();
            if ($resCS) {
                for ($j = 1; $j <= 8; $j++) {
                    $colName = "CodigoSalida" . ($j === 1 ? "" : $j);
                    if (isset($resCS[$colName])) {
                        $resCS[$colName] = decryptDB($resCS[$colName]);
                    }
                }
                $valCS = $resCS;
            } else {
                $valCS = 'N/A';
            }
        } else {
            $stmtCS = safePrepare($mysqli, "SELECT * FROM tblCodigoSalida WHERE idProyecto = ? AND idRecompensa = ? AND Activo = 1 LIMIT 1");
            $stmtCS->bind_param("ii", $codigo['idProyecto'], $idRecompensa);
            $stmtCS->execute();
            $codigoSalida = $stmtCS->get_result()->fetch_assoc();
            if (!$codigoSalida) {
                $stmtCS2 = safePrepare($mysqli, "SELECT * FROM tblCodigoSalida WHERE idRecompensa = ? AND Activo = 1 LIMIT 1");
                $stmtCS2->bind_param("i", $idRecompensa);
                $stmtCS2->execute();
                $codigoSalida = $stmtCS2->get_result()->fetch_assoc();
            }
            if ($codigoSalida) {
                for ($j = 1; $j <= 8; $j++) {
                    $colName = "CodigoSalida" . ($j === 1 ? "" : $j);
                    if (isset($codigoSalida[$colName])) {
                        $codigoSalida[$colName] = decryptDB($codigoSalida[$colName]);
                    }
                }
                $idCS = $codigoSalida['idCodigoSalida'];
                $valCS = $codigoSalida;
            } else {
                $valCS = 'N/A';
            }
        }

        // Si es multirecompensa, buscamos los campos específicos de impresión en tblRecompensaProyecto
        if (isset($codigo['multiRecompensa']) && $codigo['multiRecompensa'] == 1) {
            $stmtRP = safePrepare($mysqli, "
                SELECT nombrePdf, ejeX, ejeY, fuenteTexto, colorTexto, numeroPaginas,
                       numeroCodigos, MontoRecarga, ejeX2, ejeY2, ejeX3, ejeY3, ejeX4, ejeY4,
                       ejeXMonto, ejeYMonto, montoVariable, colorTextoMonto, fuenteTextoMonto,
                       esQr, tamanoQr, ejeXQr, ejeYQr
                FROM tblRecompensaProyecto 
                WHERE idProyecto = ? AND idRecompensa = ?
            ");
            $stmtRP->bind_param("ii", $codigo['idProyecto'], $idRecompensa);
            $stmtRP->execute();
            $rpConfig = $stmtRP->get_result()->fetch_assoc();
            if ($rpConfig) {
                // Sobrescribir de manera dinámica cualquier campo no nulo ni vacío
                foreach ($rpConfig as $key => $val) {
                    if ($val !== null && $val !== '') {
                        $codigo[$key] = $val;
                    }
                }
            }
        }

        // 3. Generar PDF (Solo si NO es Tiempo Aire)
        writeLog("Generando PDF para Proyecto: " . $codigo['idProyecto']);
        $pdfUrl = generateCouponPDF($codigo, $valCS);
        writeLog("PDF Generado: $pdfUrl");
    } else {
        writeLog("Es Tiempo Aire: Saltando PDF y CodigoSalida");
    }

    // 4. Registrar en tblRegistro
    $token = bin2hex(openssl_random_pseudo_bytes(80));
    $token2 = hash('ripemd320', $token);
    
    $stmtInsertReg = safePrepare($mysqli, "INSERT INTO tblRegistro (idUsuario, idCodigoEntrada, idCodigoSalida, FechaRegistro, Token, ArchivoRecompensa, idProyecto) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmtInsertReg->bind_param("iiisssi", $idUsuario, $codigo['idCodigoEntrada'], $idCS, $date, $token2, $pdfUrl, $codigo['idProyecto']);
    $stmtInsertReg->execute();
    $idReg = $mysqli->insert_id;
    writeLog("Registro creado en tblRegistro. ID: $idReg");

    // 5. Quemar códigos
    $stmtUpdateCE = safePrepare($mysqli, "UPDATE tblCodigoEntrada SET Activo = 0, FechaAsignado = ? WHERE idCodigoEntrada = ?");
    $stmtUpdateCE->bind_param("si", $date, $codigo['idCodigoEntrada']);
    $stmtUpdateCE->execute();

    if ($idCS > 0) {
        $stmtUpdateCS = safePrepare($mysqli, "UPDATE tblCodigoSalida SET Activo = 0, FechaAsignado = ? WHERE idCodigoSalida = ?");
        $stmtUpdateCS->bind_param("si", $date, $idCS);
        $stmtUpdateCS->execute();
    }

    return [
        'success' => true,
        'status' => 'SUCCESS',
        'pdfUrl' => $pdfUrl,
        'idRegistro' => $idReg,
        'message' => '¡Felicidades! Tu cupón ha sido generado.'
    ];
}

function setPDFTextColor($pdf, $colorHex) {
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
    if (strlen($colorHex) == 6) {
        $r = hexdec(substr($colorHex, 0, 2));
        $g = hexdec(substr($colorHex, 2, 2));
        $b = hexdec(substr($colorHex, 4, 2));
        $pdf->SetTextColor($r, $g, $b);
    } elseif (strlen($colorHex) == 3) {
        $r = hexdec(str_repeat(substr($colorHex, 0, 1), 2));
        $g = hexdec(str_repeat(substr($colorHex, 1, 1), 2));
        $b = hexdec(str_repeat(substr($colorHex, 2, 1), 2));
        $pdf->SetTextColor($r, $g, $b);
    } else {
        $pdf->SetTextColor(0, 0, 0);
    }
}

function generateCouponPDF($proyecto, $codigoSalida) {
    $libPath = '/home/customer/www/prestaprenda.qrewards.com.mx/public_html/restAPI/application/libraries/';
    require_once($libPath . 'fpdf181/fpdf.php');
    require_once($libPath . 'fpdi2/src/autoload.php');

    // Si no se configuró PDF o no existe en el servidor, lanzar excepción clara para no quemar el código/token con un 404
    if (empty($proyecto['nombrePdf'])) {
        throw new Exception("La recompensa seleccionada no tiene una plantilla PDF configurada en el proyecto.");
    }

    $templatePath = __DIR__ . '/qpn/' . $proyecto['nombrePdf'];
    if (!file_exists($templatePath)) {
        $altTemplatePath = '/home/customer/www/prestaprenda.qrewards.com.mx/public_html/restAPI/qpn/' . $proyecto['nombrePdf'];
        if (file_exists($altTemplatePath)) {
            $templatePath = $altTemplatePath;
        } else {
            throw new Exception("No se encontró la plantilla PDF en el servidor: " . $proyecto['nombrePdf']);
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

    // Aplicar color para los códigos
    setPDFTextColor($pdf, $proyecto['colorTexto'] ?? '#000000');

    // Determinar cuántos códigos imprimir (1 a 4)
    $numCodigos = (int)($proyecto['numeroCodigos'] ?? 1);
    if ($numCodigos < 1) $numCodigos = 1;
    if ($numCodigos > 4) $numCodigos = 4;

    // Código 1
    $val = is_array($codigoSalida) ? ($codigoSalida['CodigoSalida'] ?? 'N/A') : $codigoSalida;
    $esQr = (!empty($proyecto['esQr']) && $proyecto['esQr'] == 1);
    $tamanoQr = (!empty($proyecto['tamanoQr']) && (int)$proyecto['tamanoQr'] > 0) ? (int)$proyecto['tamanoQr'] : 35;

    if ($esQr && !empty($val) && $val !== 'N/A') {
        // Cargar phpqrcode si no está cargada
        if (!class_exists('QRcode')) {
            $localQrLib = __DIR__ . '/library/phpqrcode/qrlib.php';
            $altServerQrLib = '/home/customer/www/qrewards.com.mx/public_html/corporativo/backend/library/phpqrcode/qrlib.php';
            $serverQrLib = '/home/customer/www/prestaprenda.qrewards.com.mx/public_html/back/library/phpqrcode/qrlib.php';
            if (file_exists($localQrLib)) {
                require_once $localQrLib;
            } elseif (file_exists($altServerQrLib)) {
                require_once $altServerQrLib;
            } elseif (file_exists($serverQrLib)) {
                require_once $serverQrLib;
            }
        }

        $tmpQrFile = sys_get_temp_dir() . '/qr_' . uniqid() . '_' . rand(1000, 9999) . '.png';
        if (class_exists('QRcode')) {
            \QRcode::png($val, $tmpQrFile, 'H', 6, 2);
            if (file_exists($tmpQrFile)) {
                $qrX = (float)(!empty($proyecto['ejeXQr']) ? $proyecto['ejeXQr'] : ($proyecto['ejeX'] ?: 50));
                $qrY = (float)(!empty($proyecto['ejeYQr']) ? $proyecto['ejeYQr'] : ($proyecto['ejeY'] ?: 50));
                $pdf->Image($tmpQrFile, $qrX, $qrY, $tamanoQr, $tamanoQr);
                @unlink($tmpQrFile);
            }
        }
    } else {
        $pdf->SetFont('Arial', 'B', $proyecto['fuenteTexto'] ?: 12);
        $pdf->SetXY($proyecto['ejeX'] ?: 50, $proyecto['ejeY'] ?: 50);
        $pdf->Write(10, $val);
    }

    // Código 2
    if ($numCodigos >= 2) {
        $pdf->SetFont('Arial', 'B', $proyecto['fuenteTexto'] ?: 12);
        $pdf->SetXY($proyecto['ejeX2'] ?: 50, $proyecto['ejeY2'] ?: 50);
        $val2 = is_array($codigoSalida) ? ($codigoSalida['CodigoSalida2'] ?? '') : '';
        $pdf->Write(10, $val2);
    }

    // Código 3
    if ($numCodigos >= 3) {
        $pdf->SetFont('Arial', 'B', $proyecto['fuenteTexto'] ?: 12);
        $pdf->SetXY($proyecto['ejeX3'] ?: 50, $proyecto['ejeY3'] ?: 50);
        $val3 = is_array($codigoSalida) ? ($codigoSalida['CodigoSalida3'] ?? '') : '';
        $pdf->Write(10, $val3);
    }

    // Código 4
    if ($numCodigos >= 4) {
        $pdf->SetFont('Arial', 'B', $proyecto['fuenteTexto'] ?: 12);
        $pdf->SetXY($proyecto['ejeX4'] ?: 50, $proyecto['ejeY4'] ?: 50);
        $val4 = is_array($codigoSalida) ? ($codigoSalida['CodigoSalida4'] ?? '') : '';
        $pdf->Write(10, $val4);
    }

    // --- IMPRIMIR EL MONTO (SI ES MONTO VARIABLE = 1) ---
    if (isset($proyecto['montoVariable']) && $proyecto['montoVariable'] == 1) {
        $montoImprimir = '';
        if (!empty($proyecto['MontoRecarga'])) {
            $montoImprimir = $proyecto['MontoRecarga'];
        } elseif (!empty($proyecto['monto'])) {
            $montoImprimir = $proyecto['monto'];
        }

        if (!empty($montoImprimir) && !empty($proyecto['ejeXMonto']) && !empty($proyecto['ejeYMonto'])) {
            $fontSizeMonto = $proyecto['fuenteTextoMonto'] ?: ($proyecto['fuenteTexto'] ?: 12);
            $pdf->SetFont('Arial', 'B', $fontSizeMonto);
            
            // Aplicar color para el monto
            setPDFTextColor($pdf, $proyecto['colorTextoMonto'] ?? $proyecto['colorTexto'] ?? '#000000');
            
            $pdf->SetXY($proyecto['ejeXMonto'], $proyecto['ejeYMonto']);
            if (is_numeric($montoImprimir)) {
                $montoFormateado = '$' . number_format((float)$montoImprimir, 2);
            } else {
                $montoFormateado = $montoImprimir;
            }
            $pdf->Write(10, $montoFormateado);
        }
    }

    // Importar páginas adicionales (2..N) si la plantilla tiene términos/instrucciones en páginas subsecuentes
    $maxPages = !empty($proyecto['numeroPaginas']) && (int)$proyecto['numeroPaginas'] > 1
                ? min((int)$proyecto['numeroPaginas'], $totalSourcePages)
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

    $outputDir = __DIR__ . '/pdfs/';
    if (!is_dir($outputDir)) {
        @mkdir($outputDir, 0755, true);
    }
    $fileName = 'coupon_' . time() . '_' . rand(1000, 9999) . '.pdf';
    $fullPath = $outputDir . $fileName;
    
    $pdf->Output($fullPath, 'F');
    @chmod($fullPath, 0644);

    // Guardar copia de respaldo en restAPI/pdfs/
    $waPdfDir = '/home/customer/www/prestaprenda.qrewards.com.mx/public_html/restAPI/pdfs/';
    if (is_dir($waPdfDir)) {
        @copy($fullPath, $waPdfDir . $fileName);
        @chmod($waPdfDir . $fileName, 0644);
    }

    // Retornamos endpoint de descarga directa en el mismo dominio (con Content-Disposition: attachment)
    return 'https://qrewards.com.mx/corporativo/backend/api.php?action=download_coupon&file=' . urlencode($fileName);
}

function downloadCoupon() {
    $file = basename($_GET['file'] ?? '');
    if (empty($file) || strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'pdf') {
        http_response_code(404);
        echo 'Cupón no válido.';
        exit;
    }

    $localPath = __DIR__ . '/pdfs/' . $file;
    $waPath = '/home/customer/www/prestaprenda.qrewards.com.mx/public_html/restAPI/pdfs/' . $file;
    $targetPath = file_exists($localPath) ? $localPath : (file_exists($waPath) ? $waPath : '');

    if ($targetPath === '') {
        http_response_code(404);
        echo 'El archivo del cupón no fue encontrado.';
        exit;
    }

    if (ob_get_level()) {
        @ob_end_clean();
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="Cupon.pdf"');
    header('Content-Length: ' . filesize($targetPath));
    header('Cache-Control: private, max-age=0, must-revalidate');
    readfile($targetPath);
    exit;
}

function getTelefonia($mysqli) {
    $result = $mysqli->query("SELECT idTelefonia, Telefonia, SKU FROM tblTelefonia WHERE Activo = 1");
    $telefonia = [];
    while ($row = $result->fetch_assoc()) $telefonia[] = $row;
    echo json_encode($telefonia);
}

function processRecharge($mysqli) {
    $data = getDecryptedInput();
    $phone = $data['phone'] ?? '';
    $idTelefonia = (int)($data['idTelefonia'] ?? 0);
    $code = $data['code'] ?? '';
    $token = trim((string)($data['token'] ?? ''));
    $email = $data['email'] ?? '';
    $idRecompensa = (int)($data['idRecompensa'] ?? 0);

    // 1. Validar por Token (WhatsApp urlExterna) o por Código de Entrada (Web)
    if (!empty($token)) {
        $stmtTok = safePrepare($mysqli, "SELECT idRegistro, idUsuario, idProyecto, Estatus, idCodigoSalida, ArchivoRecompensa FROM tblRegistro WHERE Token = ? LIMIT 1");
        $stmtTok->bind_param("s", $token);
        $stmtTok->execute();
        $regTok = $stmtTok->get_result()->fetch_assoc();

        if (!$regTok || (int)$regTok['Estatus'] !== 0 || (int)$regTok['idCodigoSalida'] > 0 || !empty($regTok['ArchivoRecompensa'])) {
            echo json_encode(['error' => 'Esta recarga ya ha sido procesada o el enlace no es válido.']);
            return;
        }
        $idRegistro = (int)$regTok['idRegistro'];
        $idProyecto = (int)$regTok['idProyecto'];

        // Obtener SKU de telefonía y CodigoRecarga (de tblRecompensa o MontoRecarga de tblRecompensaProyecto/tblProyecto)
        $stmtSku = safePrepare($mysqli, "
            SELECT t.SKU as Prefijo, r.CodigoRecarga, rp.MontoRecarga as rpMonto, p.MontoRecarga as pMonto
            FROM tblTelefonia t
            JOIN tblRecompensa r ON r.idRecompensa = ?
            JOIN tblProyecto p ON p.idProyecto = ?
            LEFT JOIN tblRecompensaProyecto rp ON rp.idProyecto = p.idProyecto AND rp.idRecompensa = r.idRecompensa
            WHERE t.idTelefonia = ?
        ");
        $stmtSku->bind_param("iii", $idRecompensa, $idProyecto, $idTelefonia);
        $stmtSku->execute();
        $skuData = $stmtSku->get_result()->fetch_assoc();
        $sufijoRaw = !empty($skuData['CodigoRecarga'])
                     ? trim((string)$skuData['CodigoRecarga'])
                     : (!empty($skuData['rpMonto']) ? trim((string)$skuData['rpMonto']) : trim((string)($skuData['pMonto'] ?? '')));
        $sufijo = ctype_digit($sufijoRaw) ? str_pad((string)(int)$sufijoRaw, 3, '0', STR_PAD_LEFT) : $sufijoRaw;
        $sku = ($skuData['Prefijo'] ?? '') . $sufijo;

        if (empty($skuData['Prefijo']) || empty($sufijo)) {
            echo json_encode(['error' => 'Configuración de recarga no válida (SKU incompleto)']);
            return;
        }

        // Marcar registro preventivamente como utilizado para evitar doble recarga
        $stmtLock = safePrepare($mysqli, "UPDATE tblRegistro SET Estatus = 1, Activo = 0 WHERE idRegistro = ?");
        $stmtLock->bind_param("i", $idRegistro);
        $stmtLock->execute();

        $result = [
            'success' => true,
            'status' => 'SUCCESS',
            'idRegistro' => $idRegistro,
            'message' => 'Tu recarga ha sido procesada con éxito.'
        ];
    } else {
        $stmt = safePrepare($mysqli, "SELECT ce.*, p.*, ce.Activo as codigoActivo FROM tblCodigoEntrada ce JOIN tblProyecto p ON ce.idProyecto = p.idProyecto WHERE ce.CodigoEntrada = ?");
        $stmt->bind_param("s", $code);
        $stmt->execute();
        $codigo = $stmt->get_result()->fetch_assoc();

        if (!$codigo || $codigo['codigoActivo'] == 0) {
            echo json_encode(['error' => 'Este código ya ha sido procesado o no es válido.']);
            return;
        }

        // 2. Obtener SKU de telefonía y CodigoRecarga de recompensa
        $stmtSku = safePrepare($mysqli, "
            SELECT t.SKU as Prefijo, r.CodigoRecarga 
            FROM tblTelefonia t, tblRecompensa r 
            WHERE t.idTelefonia = ? AND r.idRecompensa = ?
        ");
        $stmtSku->bind_param("ii", $idTelefonia, $idRecompensa);
        $stmtSku->execute();
        $skuData = $stmtSku->get_result()->fetch_assoc();
        
        $sufijoRaw = trim((string)($skuData['CodigoRecarga'] ?? ''));
        $sufijo = ctype_digit($sufijoRaw) ? str_pad((string)(int)$sufijoRaw, 3, '0', STR_PAD_LEFT) : $sufijoRaw;
        $sku = ($skuData['Prefijo'] ?? '') . $sufijo;

        if (empty($skuData['Prefijo']) || empty($sufijo)) {
            echo json_encode(['error' => 'Configuración de recarga no válida (SKU incompleto)']);
            return;
        }

        // 3. Registrar preventivamente en la base de datos
        $result = finalizeRedemption($mysqli, $codigo, $email, $idRecompensa);
        if (!$result['success']) {
            echo json_encode($result);
            return;
        }
        $idRegistro = $result['idRegistro'];
    }

    // Actualizamos con datos de telefonía en tblRegistro y tblUsuario
    $stmtUpdateReg = safePrepare($mysqli, "UPDATE tblRegistro SET Celular = ?, idTelefonia = ? WHERE idRegistro = ?");
    $stmtUpdateReg->bind_param("sii", $phone, $idTelefonia, $idRegistro);
    $stmtUpdateReg->execute();

    $stmtUpdateUser = safePrepare($mysqli, "UPDATE tblUsuario u JOIN tblRegistro r ON u.idUsuario = r.idUsuario SET u.Celular = ? WHERE r.idRegistro = ?");
    $stmtUpdateUser->bind_param("si", $phone, $idRegistro);
    $stmtUpdateUser->execute();

    // 4. Integración con Taecel (Producción)
    $key = 'M1Ss74dU5Gx87KCW9mCz2Imi7bc8d6adbbdb9f57410848fa9ce325a54AeAd2k04dsciF6nmEvuo7qyu37xLuP';
    $nip = 'f82dc3d9102a7591fd37a5593dc5ab17T44ui7Pib2';

    // Request TXN
    $curl = curl_init();
    curl_setopt_array($curl, array(
        CURLOPT_URL => 'https://taecel.com/app/api/RequestTXN',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => "key=$key&nip=$nip&producto=$sku&referencia=$phone",
        CURLOPT_HTTPHEADER => array('Content-Type: application/x-www-form-urlencoded'),
    ));
    $response = curl_exec($curl);
    curl_close($curl);
    $res = json_decode($response, true);

    if ($res['success']) {
        $transID = $res['data']['transID'];
        
        // Status TXN
        $curl = curl_init();
        curl_setopt_array($curl, array(
            CURLOPT_URL => 'https://taecel.com/app/api/StatusTXN',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_POSTFIELDS => "key=$key&nip=$nip&transID=$transID",
            CURLOPT_HTTPHEADER => array('Content-Type: application/x-www-form-urlencoded'),
        ));
        $response2 = curl_exec($curl);
        curl_close($curl);
        $res2 = json_decode($response2, true);

        if ($res2['success']) {
            // Éxito Total
            $stmtUpdate = safePrepare($mysqli, "UPDATE tblRegistro SET FolioRecarga = ?, TransID = ?, Saldo_Final = ? WHERE idRegistro = ?");
            $stmtUpdate->bind_param("sssi", $res2['data']['Folio'], $res2['data']['TransID'], $res2['data']['Saldo Final'], $idRegistro);
            $stmtUpdate->execute();
            
            $result['message'] = "Recarga exitosa. Folio: " . $res2['data']['Folio'];
        } else {
            // Error en Status
            $result['success'] = false;
            $result['error'] = $res2['error'];
            $result['message'] = $res2['message'];
        }
        
        // Log
        $date = date('Y-m-d H:i:s');
        $stmtLog = safePrepare($mysqli, "INSERT INTO tblLogRecarga (idRegistro, Mensaje, Codigo, FechaRegistro, Celular, idTelefonia) VALUES (?, ?, ?, ?, ?, ?)");
        $stmtLog->bind_param("issssi", $idRegistro, $res2['message'], $res2['error'], $date, $phone, $idTelefonia);
        $stmtLog->execute();

    } else {
        // Error en Request
        $result['success'] = false;
        $result['error'] = $res['error'];
        $result['message'] = $res['message'];
        
        $date = date('Y-m-d H:i:s');
        $stmtLog = safePrepare($mysqli, "INSERT INTO tblLogRecarga (idRegistro, Mensaje, Codigo, FechaRegistro, Celular, idTelefonia) VALUES (?, ?, ?, ?, ?, ?)");
        $stmtLog->bind_param("issssi", $idRegistro, $res['message'], $res['error'], $date, $phone, $idTelefonia);
        $stmtLog->execute();
    }

    echo json_encode($result);
}

function markDownloaded($mysqli) {
    $data = getDecryptedInput();
    $idRegistro = (int)($data['idRegistro'] ?? ($_GET['idRegistro'] ?? 0));

    if ($idRegistro <= 0) {
        echo json_encode(['error' => 'idRegistro requerido']);
        return;
    }

    $stmt = safePrepare($mysqli, "UPDATE tblRegistro SET FechaDescarga = NOW() WHERE idRegistro = ? AND FechaDescarga IS NULL");
    $stmt->bind_param("i", $idRegistro);
    $stmt->execute();

    echo json_encode(['success' => true, 'affected' => $stmt->affected_rows]);
}
?>
