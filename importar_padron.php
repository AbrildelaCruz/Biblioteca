<?php
session_start();
if (!isset($_SESSION['admin_autenticado']) || $_SESSION['admin_autenticado'] !== true) {
    header("Location: login.php");
    exit();
}
require_once 'conexion.php';

$mensaje = '';
$tipo = '';

// Separa "APELLIDO_PATERNO APELLIDO_MATERNO NOMBRES"
function separarNombreCompleto($texto) {
    $texto = preg_replace('/\s+/', ' ', trim($texto));
    $partes = explode(' ', $texto);
    $n = count($partes);
    if ($n === 1) {
        return [$partes[0], '', ''];
    } elseif ($n === 2) {
        // Nombre, Apellido Paterno, Apellido Materno
        return [$partes[1], $partes[0], ''];
    } else {
        $ap_pat = $partes[0];
        $ap_mat = $partes[1];
        $nombres = implode(' ', array_slice($partes, 2));
        return [$nombres, $ap_pat, $ap_mat];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['archivo_csv'])) {
    $generacion = trim($_POST['generacion'] ?? '');
    $grado = trim($_POST['grado'] ?? '');

    if ($generacion === '' || $_FILES['archivo_csv']['error'] !== UPLOAD_ERR_OK) {
        $mensaje = "⚠️ Selecciona el archivo CSV y escribe el número de Generación.";
        $tipo = "error";
    } else {
        $tmp = $_FILES['archivo_csv']['tmp_name'];
        $contenido = file_get_contents($tmp);
        if (!mb_check_encoding($contenido, 'UTF-8')) {
            $contenido = mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252');
        }
        $lineas = explode("\n", $contenido);

        // Detectar separador (, o ;)
        $sep = (substr_count($lineas[0] ?? '', ';') > substr_count($lineas[0] ?? '', ',')) ? ';' : ',';

        $stmt = $conexion->prepare("INSERT INTO padron_escolar (matricula_escolar, nombre, apellido_paterno, apellido_materno, grado, generacion)
                                    VALUES (?, ?, ?, ?, ?, ?)
                                    ON DUPLICATE KEY UPDATE
                                    nombre = VALUES(nombre),
                                    apellido_paterno = VALUES(apellido_paterno),
                                    apellido_materno = VALUES(apellido_materno),
                                    grado = VALUES(grado),
                                    generacion = VALUES(generacion)");

        $importados = 0;
        foreach ($lineas as $linea) {
            $cols = str_getcsv($linea, $sep);
            // Buscar columna numérica de 4-6 dígitos como matrícula
            $mat = '';
            $nom_raw = '';
            foreach ($cols as $idx => $val) {
                $v = trim($val);
                if ($mat === '' && preg_match('/^\d{4,8}$/', $v) && isset($cols[$idx + 1])) {
                    $siguiente = trim($cols[$idx + 1]);
                    // En 3° grado sigue N.P. (1,2,3) y luego el nombre; en 1° y 2° sigue directo el nombre
                    if (preg_match('/^\d+$/', $siguiente) && isset($cols[$idx + 2])) {
                        $mat = $v;
                        $nom_raw = trim($cols[$idx + 2]);
                    } elseif (preg_match('/[A-Za-zÁÉÍÓÚÑáéíóúñ]{2,}/', $siguiente)) {
                        $mat = $v;
                        $nom_raw = $siguiente;
                    }
                    break;
                }
            }

            if ($mat !== '' && $nom_raw !== '' && stripos($nom_raw, 'NOMBRE') === false) {
                [$nombres, $ap_pat, $ap_mat] = separarNombreCompleto($nom_raw);
                $stmt->bind_param("ssssss", $mat, $nombres, $ap_pat, $ap_mat, $grado, $generacion);
                if ($stmt->execute()) {
                    $importados++;
                }
            }
        }
        $stmt->close();
        $mensaje = "✅ ¡Listo! Se cargaron/actualizaron $importados alumnas de la Generación $generacion en el padrón oficial.";
        $tipo = "exito";
    }
}

$total_padron = $conexion->query("SELECT COUNT(*) AS t FROM padron_escolar")->fetch_assoc()['t'] ?? 0;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Importar Padrón Escolar - Biblioteca Sullivan</title>
    <link rel="stylesheet" href="style.css">
    <link rel="icon" type="image/png" href="logobiblioteca.png">
</head>
<body class="body2 pagina-importar-padron" style="background-image: url('./biblioteca3.jpeg') !important; background-position: center center !important; background-size: cover !important; background-repeat: no-repeat !important; background-attachment: fixed !important;">
    <div class="contenedor-formulario" style="max-width: 650px;">
        <h2>📥 Cargar Listas de Control Escolar</h2>
        <p style="text-align:center; color:#475569; margin-bottom:20px;">
            Alumnas activas en padrón oficial: <strong><?php echo $total_padron; ?></strong>
        </p>

        <?php if ($mensaje !== ''): ?>
            <div style="padding:12px; margin-bottom:15px; border-radius:8px; font-weight:bold; text-align:center; background:<?php echo $tipo === 'exito' ? '#d4edda' : '#f8d7da'; ?>; color:<?php echo $tipo === 'exito' ? '#155724' : '#721c24'; ?>;">
                <?php echo $mensaje; ?>
            </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data" style="display:flex; flex-direction:column; gap:15px;">
            <div class="grupo-campo">
                <label>Grado de la lista *</label>
                <select name="grado" required>
                    <option value="1">1° Grado (Secundaria)</option>
                    <option value="2">2° Grado (Secundaria)</option>
                    <option value="3">3° Grado (Secundaria)</option>
                    <option value="4">4° Grado (Bachillerato)</option>
                    <option value="5">5° Grado (Bachillerato)</option>
                </select>
            </div>
            <div class="grupo-campo">
                <label>Generación *</label>
                <input type="text" name="generacion" placeholder="Ej. 36 para 1°, 35 para 2°, 34 para 3°" required>
            </div>
            <div class="grupo-campo">
                <label>Archivo CSV guardado desde Excel *</label>
                <input type="file" name="archivo_csv" accept=".csv" required>
            </div>
            <button type="submit" class="boton-guardar" style="width:100%;">Subir Lista al Padrón</button>
        </form>
    </div>
    <div class="z1"><a class="z2" href="registrar_usuario.php">REGRESAR</a></div>
</body>
</html>