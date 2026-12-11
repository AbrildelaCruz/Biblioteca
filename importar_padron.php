<?php
session_start();
if (!isset($_SESSION['admin_autenticado']) || $_SESSION['admin_autenticado'] !== true) {
    header("Location: login.php");
    exit();
}
require_once 'conexion.php';

// 1. DESCARGA DIRECTA DE PLANTILLAS AL DAR CLIC EN LOS BOTONES
if (isset($_GET['descargar_plantilla'])) {
    $formato = $_GET['descargar_plantilla'];
    
    if ($formato === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="Plantilla_Control_Escolar.csv"');
        $salida = fopen('php://output', 'w');
        fprintf($salida, chr(0xEF).chr(0xBB).chr(0xBF)); // Para que Excel reconozca acentos y ñ
        fputcsv($salida, ['Matricula', 'Nombre Completo']);
        fputcsv($salida, ['32119', 'LOPEZ GARCIA MARIA FERNANDA']);
        fputcsv($salida, ['32120', 'MARTINEZ SANCHEZ ANA SOFIA']);
        fclose($salida);
        exit();
    } elseif ($formato === 'excel') {
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename="Plantilla_Control_Escolar.xls"');
        echo "\xEF\xBB\xBF";
        echo "<table border='1'>
                <tr>
                    <th style='background:#0F4C81; color:#FFFFFF;'>Matricula</th>
                    <th style='background:#0F4C81; color:#FFFFFF;'>Nombre Completo</th>
                </tr>
                <tr>
                    <td>32119</td>
                    <td>LOPEZ GARCIA MARIA FERNANDA</td>
                </tr>
                <tr>
                    <td>32120</td>
                    <td>MARTINEZ SANCHEZ ANA SOFIA</td>
                </tr>
              </table>";
        exit();
    }
}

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
        return [$partes[1], $partes[0], ''];
    } else {
        $ap_pat = $partes[0];
        $ap_mat = $partes[1];
        $nombres = implode(' ', array_slice($partes, 2));
        return [$nombres, $ap_pat, $ap_mat];
    }
}

// 2. PROCESAR SUBIDA DE ARCHIVO EXCEL O CSV
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['filas_json']) || isset($_FILES['archivo_csv']))) {
    $generacion = trim($_POST['generacion'] ?? '');
    $grado = trim($_POST['grado'] ?? '');

    if ($generacion === '') {
        $mensaje = "⚠️ Escribe el número de Generación.";
        $tipo = "error";
    } else {
        $filas_procesar = [];

        // Si viene leído desde JavaScript (Excel .xlsx, .xls o .csv)
        if (!empty($_POST['filas_json'])) {
            $filas_procesar = json_decode($_POST['filas_json'], true) ?? [];
        } 
        // Respaldo directo en PHP (CSV o tabla HTML de Excel)
        elseif (isset($_FILES['archivo_csv']) && $_FILES['archivo_csv']['error'] === UPLOAD_ERR_OK) {
            $tmp = $_FILES['archivo_csv']['tmp_name'];
            $contenido = file_get_contents($tmp);
            if (!mb_check_encoding($contenido, 'UTF-8')) {
                $contenido = mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252');
            }

            // Si es un archivo .xls guardado como tabla HTML
            if (stripos($contenido, '<table') !== false) {
                preg_match_all('/<tr[^>]*>(.*?)<\/tr>/is', $contenido, $tr_matches);
                foreach ($tr_matches[1] as $tr) {
                    preg_match_all('/<t[dh][^>]*>(.*?)<\/t[dh]>/is', $tr, $td_matches);
                    $filas_procesar[] = array_map('strip_tags', $td_matches[1]);
                }
            } else {
                // Si es CSV tradicional
                $lineas = explode("\n", $contenido);
                $sep = (substr_count($lineas[0] ?? '', ';') > substr_count($lineas[0] ?? '', ',')) ? ';' : ',';
                foreach ($lineas as $linea) {
                    $filas_procesar[] = str_getcsv($linea, $sep);
                }
            }
        }

        if (empty($filas_procesar)) {
            $mensaje = "⚠️ No se pudieron leer datos del archivo seleccionado.";
            $tipo = "error";
        } else {
            $stmt = $conexion->prepare("INSERT INTO padron_escolar (matricula_escolar, nombre, apellido_paterno, apellido_materno, grado, generacion)
                                        VALUES (?, ?, ?, ?, ?, ?)
                                        ON DUPLICATE KEY UPDATE
                                        nombre = VALUES(nombre),
                                        apellido_paterno = VALUES(apellido_paterno),
                                        apellido_materno = VALUES(apellido_materno),
                                        grado = VALUES(grado),
                                        generacion = VALUES(generacion)");

            $importados = 0;
            foreach ($filas_procesar as $cols) {
                if (!is_array($cols)) continue;
                
                $mat = '';
                $nom_raw = '';
                foreach ($cols as $idx => $val) {
                    $v = trim((string)$val);
                    if ($mat === '' && preg_match('/^\d{4,8}$/', $v) && isset($cols[$idx + 1])) {
                        $siguiente = trim((string)$cols[$idx + 1]);
                        if (preg_match('/^\d+$/', $siguiente) && isset($cols[$idx + 2])) {
                            $mat = $v;
                            $nom_raw = trim((string)$cols[$idx + 2]);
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
    <!-- Librería SheetJS para leer archivos Excel (.xlsx, .xls) y CSV -->
    <script src="https://sheetjs.com"></script>
</head>
<body class="body2 pagina-importar-padron" style="background-image: url('./biblioteca3.jpeg') !important; background-position: center center !important; background-size: cover !important; background-repeat: no-repeat !important; background-attachment: fixed !important;">
    <div class="contenedor-formulario" style="max-width: 680px;">
        <h2>📥 Cargar Listas de Control Escolar</h2>
        <p style="text-align:center; color:#475569; margin-bottom:15px;">
            Alumnas activas en padrón oficial: <strong><?php echo $total_padron; ?></strong>
        </p>

        <!-- GUÍA VISUAL Y BOTONES DE DESCARGA -->
        <div style="background: #F8FAFC; border: 1px dashed #94A3B8; border-radius: 8px; padding: 14px; margin-bottom: 18px; font-size: 13px; color: #334155;">
            <p style="margin: 0 0 8px 0; font-weight: bold; color: #0F4C81;">📋 Formato aceptado (Excel .xlsx, .xls o .csv):</p>
            <p style="margin: 0 0 10px 0;">Tu archivo debe contener la <strong>Matrícula</strong> (4 a 8 dígitos) seguida del <strong>Nombre Completo</strong> (empezando por apellidos), como en el ejemplo:</p>
            
            <table style="width: 100%; border-collapse: collapse; font-size: 12px; background: white; text-align: center; margin-bottom: 12px;">
                <thead>
                    <tr style="background: #E2E8F0; color: #1E293B;">
                        <th style="border: 1px solid #CBD5E1; padding: 5px;">Matricula</th>
                        <th style="border: 1px solid #CBD5E1; padding: 5px;">Nombre Completo</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td style="border: 1px solid #CBD5E1; padding: 5px;">32119</td>
                        <td style="border: 1px solid #CBD5E1; padding: 5px;">LOPEZ GARCIA MARIA FERNANDA</td>
                    </tr>
                    <tr>
                        <td style="border: 1px solid #CBD5E1; padding: 5px;">32120</td>
                        <td style="border: 1px solid #CBD5E1; padding: 5px;">MARTINEZ SANCHEZ ANA SOFIA</td>
                    </tr>
                </tbody>
            </table>

            <!-- BOTONES DE CLIC PARA DESCARGAR -->
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <button type="button" onclick="descargarPlantilla('excel')" style="background-color: #15803D; color: white; border: none; padding: 8px 14px; border-radius: 6px; cursor: pointer; font-weight: bold; font-size: 12px;">
                    📗 Descargar Plantilla Excel
                </button>
                <button type="button" onclick="descargarPlantilla('csv')" style="background-color: #0F4C81; color: white; border: none; padding: 8px 14px; border-radius: 6px; cursor: pointer; font-weight: bold; font-size: 12px;">
                    📄 Descargar Plantilla CSV
                </button>
            </div>
        </div>
    <?php if ($mensaje !== ''): ?>
            <div style="padding:12px; margin-bottom:15px; border-radius:8px; font-weight:bold; text-align:center; background:<?php echo $tipo === 'exito' ? '#d4edda' : '#f8d7da'; ?>; color:<?php echo $tipo === 'exito' ? '#155724' : '#721c24'; ?>;">
                <?php echo $mensaje; ?>
            </div>
        <?php endif; ?>

        <form id="form_importar" method="POST" enctype="multipart/form-data" style="display:flex; flex-direction:column; gap:15px;">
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
                <label>Archivo de Excel (.xlsx, .xls) o CSV *</label>
                <input type="file" id="archivo_input" name="archivo_csv" accept=".xlsx, .xls, .csv" required>
            </div>

            <input type="hidden" name="filas_json" id="filas_json">

            <button type="submit" class="boton-guardar" style="width:100%;">Subir Lista al Padrón</button>
        </form>
    </div>
    <div class="z1"><a class="z2" href="registrar_usuario.php">REGRESAR</a></div>

    <script>
    // Descargar plantilla al dar clic en los botones
    function descargarPlantilla(tipo) {
        if (tipo === 'excel') {
            if (typeof XLSX !== 'undefined') {
                const datosEjemplo = [
                    ["Matricula", "Nombre Completo"],
                    ["32119", "LOPEZ GARCIA MARIA FERNANDA"],
                    ["32120", "MARTINEZ SANCHEZ ANA SOFIA"]
                ];
                const hoja = XLSX.utils.aoa_to_sheet(datosEjemplo);
                const libro = XLSX.utils.book_new();
                XLSX.utils.book_append_sheet(libro, hoja, "Padron_Escolar");
                XLSX.writeFile(libro, "Plantilla_Control_Escolar.xlsx");
            } else {
                // Si no hay internet, descarga el Excel generado directamente por PHP
                window.location.href = "importar_padron.php?descargar_plantilla=excel";
            }
        } else if (tipo === 'csv') {
            // Descarga el CSV generado directamente por PHP
            window.location.href = "importar_padron.php?descargar_plantilla=csv";
        }
    }

    // Leer archivo Excel o CSV antes de subirlo
    document.getElementById('form_importar').addEventListener('submit', function(e) {
        const fileInput = document.getElementById('archivo_input');
        const archivo = fileInput.files[0];

        if (!archivo) return;

        if (typeof XLSX !== 'undefined') {
            e.preventDefault();
            const lector = new FileReader();
            lector.onload = function(evento) {
                const data = new Uint8Array(evento.target.result);
                const workbook = XLSX.read(data, { type: 'array' });
                const primeraHoja = workbook.SheetNames[0];
                const filas = XLSX.utils.sheet_to_json(workbook.Sheets[primeraHoja], { header: 1 });

                document.getElementById('filas_json').value = JSON.stringify(filas);
                document.getElementById('form_importar').submit();
            };
            lector.readAsArrayBuffer(archivo);
        }
    });
    </script>
</body>
</html>