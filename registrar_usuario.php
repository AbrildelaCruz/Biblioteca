<?php
session_start();
if (!isset($_SESSION['admin_autenticado']) || $_SESSION['admin_autenticado'] !== true) {
    header("Location: login.php");
    exit();
}
require_once 'conexion.php';

$mensaje = $_SESSION['mensaje'] ?? '';
$tipoMensaje = $_SESSION['tipoMensaje'] ?? '';
unset($_SESSION['mensaje'], $_SESSION['tipoMensaje']);

$modo_editar = false;
$rol_editar = '';
$id_editar = '';
$matricula = '';
$matricula_escolar = '';
$nombre = '';
$apellido_paterno = '';
$apellido_materno = '';
$madre_encargada = '';
$familia = '';
$piso = '';
$grupo = '';
$generacion = '';
$materias_guardadas = [];

// 1. DETECTAR MODO EDICIÓN
if (isset($_GET['editar_rol'], $_GET['editar_id'])) {
    $rol_editar = $_GET['editar_rol'];
    $id_editar = filter_input(INPUT_GET, 'editar_id', FILTER_VALIDATE_INT);

    if ($id_editar && $rol_editar === 'alumno') {
        $stmt = $conexion->prepare("SELECT * FROM alumnos WHERE id_Alumnos = ?");
        $stmt->bind_param("i", $id_editar);
        $stmt->execute();
        if ($fila = $stmt->get_result()->fetch_assoc()) {
            $modo_editar = true;
            $matricula = $fila['Matricula'] ?? '';
            $matricula_escolar = $fila['Matricula_escolar'] ?? '';
            $nombre = $fila['Nombre'];
            $apellido_paterno = $fila['Apellido_Paterno'] ?? '';
            $apellido_materno = $fila['Apellido_Materno'] ?? '';
            $madre_encargada = $fila['Madre_encargada'] ?? '';
            $familia = $fila['Familia'] ?? '';
            $piso = $fila['Piso'] ?? '';
            $grupo = $fila['Grupo'] ?? '';
            $generacion = $fila['Generacion'] ?? '';
        }
        $stmt->close();
    } elseif ($id_editar && $rol_editar === 'profesor') {
        $stmt = $conexion->prepare("SELECT * FROM profesores WHERE id_profesores = ?");
        $stmt->bind_param("i", $id_editar);
        $stmt->execute();
        if ($fila = $stmt->get_result()->fetch_assoc()) {
            $modo_editar = true;
            $nombre = $fila['Nombre'];
            $apellido_paterno = $fila['Apellido_Paterno'] ?? '';
            $apellido_materno = $fila['Apellido_Materno'] ?? '';
            $materias_guardadas = array_map('trim', explode(',', $fila['Materia'] ?? ''));
        }
        $stmt->close();
    }
}

// 2. DETECTAR ELIMINACIÓN
if (isset($_GET['eliminar_rol'], $_GET['eliminar_id'])) {
    $rol_del = $_GET['eliminar_rol'];
    $id_del = filter_input(INPUT_GET, 'eliminar_id', FILTER_VALIDATE_INT);

    if ($id_del && $rol_del === 'alumno') {
        $stmt = $conexion->prepare("DELETE FROM alumnos WHERE id_Alumnos = ?");
        $stmt->bind_param("i", $id_del);
        if ($stmt->execute()) {
            $_SESSION['mensaje'] = "✅ Alumno eliminado correctamente.";
            $_SESSION['tipoMensaje'] = "exito";
        } else {
            $_SESSION['mensaje'] = "❌ No se puede eliminar porque tiene préstamos registrados.";
            $_SESSION['tipoMensaje'] = "error";
        }
        $stmt->close();
        header("Location: ver_alumnos.php");
        exit();
    } elseif ($id_del && $rol_del === 'profesor') {
        $stmt = $conexion->prepare("DELETE FROM profesores WHERE id_profesores = ?");
        $stmt->bind_param("i", $id_del);
        if ($stmt->execute()) {
            $_SESSION['mensaje'] = "✅ Profesor eliminado correctamente.";
            $_SESSION['tipoMensaje'] = "exito";
        } else {
            $_SESSION['mensaje'] = "❌ No se puede eliminar porque tiene préstamos registrados.";
            $_SESSION['tipoMensaje'] = "error";
        }
        $stmt->close();
        header("Location: ver_profesores.php");
        exit();
    }
}

// 3. PROCESAR FORMULARIO (REGISTRAR O ACTUALIZAR)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rol = trim($_POST['rol'] ?? '');
    $id_post = filter_input(INPUT_POST, 'id_editar', FILTER_VALIDATE_INT);

    $nombre = trim($_POST['Nombre'] ?? '');
    $apellido_paterno = trim($_POST['Apellido_Paterno'] ?? '');
    $apellido_materno = trim($_POST['Apellido_Materno'] ?? '');

    if ($rol === '' || $nombre === '' || $apellido_paterno === '') {
        $_SESSION['mensaje'] = "⚠️ Selecciona el rol y llena al menos Nombre y Apellido Paterno.";
        $_SESSION['tipoMensaje'] = "error";
        header("Location: registrar_usuario.php");
        exit();
    }

    if ($rol === 'alumno') {
        $matricula_escolar_raw = trim($_POST['Matricula_escolar'] ?? '');
        $matricula_escolar = ($matricula_escolar_raw !== '') ? $matricula_escolar_raw : null;
        $madre_encargada = trim($_POST['Madre_encargada'] ?? '');
        $familia = trim($_POST['Familia'] ?? '');
        $piso = trim($_POST['Piso'] ?? '');
        $grupo = trim($_POST['Grupo'] ?? '');
        $generacion = trim($_POST['Generacion'] ?? '');

        if ($matricula_escolar !== null) {
            if ($id_post) {
                $stmt_mat = $conexion->prepare("SELECT id_Alumnos, Nombre, Apellido_Paterno FROM alumnos WHERE TRIM(Matricula_escolar) = ? AND id_Alumnos != ?");
                $stmt_mat->bind_param("si", $matricula_escolar, $id_post);
            } else {
                $stmt_mat = $conexion->prepare("SELECT id_Alumnos, Nombre, Apellido_Paterno FROM alumnos WHERE TRIM(Matricula_escolar) = ?");
                $stmt_mat->bind_param("s", $matricula_escolar);
            }
            $stmt_mat->execute();
            if ($fila_mat = $stmt_mat->get_result()->fetch_assoc()) {
                $stmt_mat->close();
                $_SESSION['mensaje'] = "⚠️ La matrícula de Control Escolar '$matricula_escolar' ya está registrada para {$fila_mat['Nombre']} {$fila_mat['Apellido_Paterno']}.";
                $_SESSION['tipoMensaje'] = "error";
                header("Location: registrar_usuario.php" . ($id_post ? "?editar_rol=alumno&editar_id=$id_post" : ""));
                exit();
            }
            $stmt_mat->close();
        }

        try {
            if ($id_post) {
                $stmt = $conexion->prepare("UPDATE alumnos SET Matricula_escolar = ?, Nombre = ?, Apellido_Paterno = ?, Apellido_Materno = ?, Madre_encargada = ?, Familia = ?, Piso = ?, Grupo = ?, Generacion = ? WHERE id_Alumnos = ?");
                $stmt->bind_param("sssssssssi", $matricula_escolar, $nombre, $apellido_paterno, $apellido_materno, $madre_encargada, $familia, $piso, $grupo, $generacion, $id_post);
                $msg_ok = "✅ Alumno actualizado correctamente.";
            } else {
                $res_max = $conexion->query("SELECT IFNULL(MAX(id_Alumnos), 0) + 1 AS sig FROM alumnos");
                $sig = intval($res_max->fetch_assoc()['sig']);
                do {
                    $matricula = 'SUL-26-' . str_pad($sig, 3, '0', STR_PAD_LEFT);
                    $chk = $conexion->prepare("SELECT id_Alumnos FROM alumnos WHERE Matricula = ?");
                    $chk->bind_param("s", $matricula);
                    $chk->execute();
                    $existe_mat = $chk->get_result()->num_rows > 0;
                    $chk->close();
                    if ($existe_mat) $sig++;
                } while ($existe_mat);

                $stmt = $conexion->prepare("INSERT INTO alumnos (Matricula, Matricula_escolar, Nombre, Apellido_Paterno, Apellido_Materno, Madre_encargada, Familia, Piso, Grupo, Generacion) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("ssssssssss", $matricula, $matricula_escolar, $nombre, $apellido_paterno, $apellido_materno, $madre_encargada, $familia, $piso, $grupo, $generacion);
                $msg_ok = "✅ Alumno registrado correctamente. Matrícula Sistema: $matricula" . ($matricula_escolar !== null ? " | Escolar: $matricula_escolar" : "");
            }

            if ($stmt && $stmt->execute()) {
                $_SESSION['mensaje'] = $msg_ok;
                $_SESSION['tipoMensaje'] = "exito";
                $stmt->close();
                header("Location: ver_alumnos.php");
                exit();
            } else {
                throw new Exception($conexion->error);
            }
        } catch (Throwable $e) {
            $_SESSION['mensaje'] = ($e->getCode() == 1062)
                ? "⚠️ Ya existe un alumno registrado con esa Matrícula de Control Escolar."
                : "❌ Error al guardar alumno: " . $e->getMessage();
            $_SESSION['tipoMensaje'] = "error";
            header("Location: registrar_usuario.php");
            exit();
        }

    } elseif ($rol === 'profesor') {
        $materias_arr = $_POST['Materia'] ?? [];
        $materia = is_array($materias_arr) ? implode(', ', $materias_arr) : trim($materias_arr);

        if ($materia === '') {
            $_SESSION['mensaje'] = "⚠️ Selecciona al menos una Academia para el docente.";
            $_SESSION['tipoMensaje'] = "error";
            header("Location: registrar_usuario.php");
            exit();
        }

        try {
            if ($id_post) {
                $stmt = $conexion->prepare("UPDATE profesores SET Nombre = ?, Apellido_Paterno = ?, Apellido_Materno = ?, Materia = ? WHERE id_profesores = ?");
                $stmt->bind_param("ssssi", $nombre, $apellido_paterno, $apellido_materno, $materia, $id_post);
                $msg_ok = "✅ Profesor actualizado correctamente.";
            } else {
                $res_max = $conexion->query("SELECT IFNULL(MAX(id_profesores), 0) + 1 AS sig FROM profesores");
                $sig = intval($res_max->fetch_assoc()['sig']);
                do {
                    $matricula = 'DOC-26-' . str_pad($sig, 3, '0', STR_PAD_LEFT);
                    $chk = $conexion->prepare("SELECT id_profesores FROM profesores WHERE Matricula = ?");
                    $chk->bind_param("s", $matricula);
                    $chk->execute();
                    $existe_mat = $chk->get_result()->num_rows > 0;
                    $chk->close();
                    if ($existe_mat) $sig++;
                } while ($existe_mat);
                 $stmt = $conexion->prepare("INSERT INTO profesores (Matricula, Nombre, Apellido_Paterno, Apellido_Materno, Materia) VALUES (?, ?, ?, ?, ?)");
                $stmt->bind_param("sssss", $matricula, $nombre, $apellido_paterno, $apellido_materno, $materia);
                $msg_ok = "✅ Profesor registrado correctamente con matrícula $matricula.";
            }

            if ($stmt && $stmt->execute()) {
                $_SESSION['mensaje'] = $msg_ok;
                $_SESSION['tipoMensaje'] = "exito";
                $stmt->close();
                header("Location: ver_profesores.php");
                exit();
            } else {
                throw new Exception($conexion->error);
            }
        } catch (Throwable $e) {
            $_SESSION['mensaje'] = "❌ Error al guardar profesor: " . $e->getMessage();
            $_SESSION['tipoMensaje'] = "error";
            header("Location: registrar_usuario.php");
            exit();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registro de Usuarios - Biblioteca Sullivan</title>
    <link rel="stylesheet" href="style.css?v=<?php echo time(); ?>">
    <link rel="icon" type="image/png" href="logobiblioteca.png">
</head>
<body class="body2 registrar-usuario">

    <?php if ($mensaje !== ''): ?>
        <div class="alerta <?php echo $tipoMensaje; ?>" style="padding: 12px; margin: 15px auto; max-width: 750px; text-align: center; border-radius: 8px; font-weight: bold; background-color: <?php echo $tipoMensaje === 'exito' ? '#d4edda' : '#f8d7da'; ?>; color: <?php echo $tipoMensaje === 'exito' ? '#155724' : '#721c24'; ?>;">
            <?php echo $mensaje; ?>
        </div>
    <?php endif; ?>

    <div class="contenedor-formulario" style="max-width: 780px;">
        <h2><?php echo $modo_editar ? '📝 Modificar Usuario' : '👥 Registro de Usuarios'; ?></h2>

        <form method="POST" action="registrar_usuario.php" style="display: flex; flex-direction: column; gap: 16px;">
            <input type="hidden" name="id_editar" value="<?php echo $id_editar; ?>">

            <div class="grupo-campo">
                <label>Rol del Usuario *</label>
                <select name="rol" id="select_rol" required onchange="alternarCamposRol()" <?php echo $modo_editar ? 'style="pointer-events:none; background:#F1F5F9;"' : ''; ?>>
                    <option value="">-- Selecciona Alumno o Profesor --</option>
                    <option value="alumno" <?php echo ($rol_editar === 'alumno') ? 'selected' : ''; ?>>Alumno</option>
                    <option value="profesor" <?php echo ($rol_editar === 'profesor') ? 'selected' : ''; ?>>Profesor</option>
                </select>
            </div>
            <div id="campos_alumno_top" style="display: <?php echo ($rol_editar === 'alumno') ? 'block' : 'none'; ?>;">
    <div class="grupo-campo">
        <label>Matrícula *</label>
        <input type="text" name="Matricula_escolar" id="input_matricula_escolar" value="<?php echo htmlspecialchars($matricula_escolar); ?>" placeholder="Escribe la matrícula (ej. 32119)" maxlength="30" autocomplete="off">
        <small id="estado_busqueda_mat" style="display:block; margin-top:5px; font-weight:600; color:#475569;"></small>
    </div>
</div>

<!-- 2. CUADROS INDEPENDIENTES DE NOMBRE Y APELLIDOS -->
<div class="grid-dos-columnas" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 15px;">
    <div class="grupo-campo" style="position: relative;">
        <label>Nombre(s) *</label>
        <input type="text" name="Nombre" id="input_nombre" value="<?php echo htmlspecialchars($nombre); ?>" placeholder="Escribe el nombre para buscar" maxlength="100" autocomplete="off" required>
        <div id="sugerencias_nombre" style="display:none; position:absolute; top:100%; left:0; right:0; background:#fff; border:1px solid #CBD5E1; border-radius:6px; max-height:220px; overflow-y:auto; z-index:1000; box-shadow:0 4px 6px rgba(0,0,0,0.1);"></div>
    </div>
    <div class="grupo-campo">
        <label>Apellido Paterno *</label>
        <input type="text" name="Apellido_Paterno" id="input_ap_paterno" value="<?php echo htmlspecialchars($apellido_paterno); ?>" maxlength="100" required>
    </div>
    <div class="grupo-campo">
        <label>Apellido Materno</label>
        <input type="text" name="Apellido_Materno" id="input_ap_materno" value="<?php echo htmlspecialchars($apellido_materno); ?>" maxlength="100">
    </div>
</div>

          
            <?php if ($modo_editar && $rol_editar === 'alumno'): ?>
                <div class="grupo-campo">
                    <label>Matrícula del Sistema</label>
                    <input type="text" value="<?php echo htmlspecialchars($matricula); ?>" readonly style="background: #F1F5F9; color: #475569; font-weight: bold;">
                </div>
            <?php endif; ?>

            <div class="grid-dos-columnas" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 15px;">
                <div class="grupo-campo" style="position: relative;">
                    <label>Nombre(s) *</label>
                    <input type="text" name="Nombre" id="input_nombre" value="<?php echo htmlspecialchars($nombre); ?>" maxlength="100" autocomplete="off" required>
                    <div id="sugerencias_nombre" style="display:none; position:absolute; top:100%; left:0; right:0; background:#fff; border:1px solid #CBD5E1; border-radius:6px; max-height:220px; overflow-y:auto; z-index:1000; box-shadow:0 4px 6px rgba(0,0,0,0.1);"></div>
                </div>
                <div class="grupo-campo">
                    <label>Apellido Paterno *</label>
                    <input type="text" name="Apellido_Paterno" id="input_ap_paterno" value="<?php echo htmlspecialchars($apellido_paterno); ?>" maxlength="100" required>
                </div>
                <div class="grupo-campo">
                    <label>Apellido Materno</label>
                    <input type="text" name="Apellido_Materno" id="input_ap_materno" value="<?php echo htmlspecialchars($apellido_materno); ?>" maxlength="100">
                </div>
            </div>

            <div id="campos_alumno" style="display: <?php echo ($rol_editar === 'alumno') ? 'grid' : 'none'; ?>; grid-template-columns: 1fr 1fr; gap: 15px;">
                <div class="grupo-campo">
                    <label>Madre Encargada *</label>
                    <input type="text" name="Madre_encargada" value="<?php echo htmlspecialchars($madre_encargada); ?>" maxlength="100">
                </div>
                <div class="grupo-campo">
                    <label>Familia *</label>
                    <input type="text" name="Familia" value="<?php echo htmlspecialchars($familia); ?>" maxlength="100">
                </div>
                <div class="grupo-campo">
                    <label>Piso *</label>
                    <input type="text" name="Piso" value="<?php echo htmlspecialchars($piso); ?>" maxlength="20">
                </div>
                <div class="grupo-campo">
                    <label>Grado / Grupo *</label>
                    <input type="text" name="Grupo" value="<?php echo htmlspecialchars($grupo); ?>" maxlength="20">
                </div>
                <div class="grupo-campo">
                    <label>Generación *</label>
                    <input type="text" name="Generacion" id="input_generacion" value="<?php echo htmlspecialchars($generacion); ?>" maxlength="20">
                </div>
            </div>

            <div id="campos_profesor" style="display: <?php echo ($rol_editar === 'profesor') ? 'block' : 'none'; ?>;">
                <label style="font-weight: 600; font-size: 14px; color: #1E293B; display: block; margin-bottom: 8px;">Academia / Materia(s) *</label>
                <div class="grid-checkboxes">
                    <?php
                    $academias = [
                        'Informática, Contabilidad y Electrónica',
                        'Gastronomia y Enfermeria',
                        'Educación Física Y Artes',
                        'Manufactura del Vestido',
                        'Lengua y Comunicación',
                        'Ciencias Sociales',
                        'Ciencias Naturales',
                        'Matemáticas',
                        'Idiomas',
                        'Catecismo',
                    ];
                    foreach ($academias as $ac):
                        $checked = in_array($ac, $materias_guardadas) ? 'checked' : '';
                    ?>
                        <label class="opcion-checkbox">
                            <input type="checkbox" name="Materia[]" value="<?php echo $ac; ?>" <?php echo $checked; ?>> <?php echo $ac; ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <button type="submit" class="boton-guardar" style="width: 100%; margin-top: 10px;">
                <?php echo $modo_editar ? 'Actualizar Usuario' : 'Guardar Usuario'; ?>
            </button>

            <?php if ($modo_editar): ?>
                <a href="<?php echo ($rol_editar === 'alumno') ? 'ver_alumnos.php' : 'ver_profesores.php'; ?>" style="text-align: center; color: #DC3545; font-weight: bold; text-decoration: none;">❌ Cancelar Edición</a>
            <?php endif; ?>
        </form>

        <div style="display: flex; gap: 10px; flex-wrap: wrap; margin-top: 20px;">
            <a href="ver_alumnos.php" style="flex: 1; text-align: center; background-color: #0F4C81; color: white; padding: 10px; border-radius: 6px; text-decoration: none; font-weight: bold;">👥 Ver Alumnos</a>
            <a href="ver_profesores.php" style="flex: 1; text-align: center; background-color: #28a745; color: white; padding: 10px; border-radius: 6px; text-decoration: none; font-weight: bold;">👨‍🏫 Ver Profesores</a>
            <a href="importar_padron.php" style="flex: 1; text-align: center; background-color: #D97706; color: white; padding: 10px; border-radius: 6px; text-decoration: none; font-weight: bold;">📥 Cargar Padrón Escolar</a>
        </div>
    </div>

    <div class="z1">
        <a class="z2" href="registro.php">REGRESAR</a>
    </div>

    <script>
    function alternarCamposRol() {
        const rol = document.getElementById('select_rol').value;
        const esAlumno = (rol === 'alumno');
        document.getElementById('campos_alumno_top').style.display = esAlumno ? 'block' : 'none';
        document.getElementById('campos_alumno').style.display = esAlumno ? 'grid' : 'none';
        document.getElementById('campos_profesor').style.display = (rol === 'profesor') ? 'block' : 'none';
    }

    const inputMatEscolar = document.getElementById('input_matricula_escolar');
    const estadoBusqueda = document.getElementById('estado_busqueda_mat');
    let timerMat = null;

    if (inputMatEscolar) {
        inputMatEscolar.addEventListener('input', function () {
                 clearTimeout(timerMat);
            const mat = this.value.trim();

            if (mat.length < 3) {
                estadoBusqueda.style.color = '#475569';
                estadoBusqueda.textContent = '';
                return;
            }

            timerMat = setTimeout(() => {
                fetch('buscar_matricula_escolar.php?mat=' + encodeURIComponent(mat))
                    .then(res => res.json())
                    .then(data => {
                        if (data.encontrado && data.datos) {
                            document.getElementById('input_nombre').value = data.datos.nombre || '';
                            document.getElementById('input_ap_paterno').value = data.datos.apellido_paterno || '';
                            document.getElementById('input_ap_materno').value = data.datos.apellido_materno || '';
                            document.getElementById('input_generacion').value = data.datos.generacion || '';
                            estadoBusqueda.style.color = '#15803D';
                            estadoBusqueda.textContent = '✅ Encontrada: ' + data.datos.nombre + ' ' + data.datos.apellido_paterno;
                        } else {
                            estadoBusqueda.style.color = '#B45309';
                            estadoBusqueda.textContent = '⚠️ Matrícula no encontrada en el padrón.';
                        }
                    })
                    .catch(err => console.error('Error:', err));
            }, 250);
        });
    }

    const inputNombre = document.getElementById('input_nombre');
    const boxSugerencias = document.getElementById('sugerencias_nombre');
    let timerNom = null;

    if (inputNombre && boxSugerencias) {
        inputNombre.addEventListener('input', function () {
            clearTimeout(timerNom);
            const rol = document.getElementById('select_rol').value;
            const texto = this.value.trim();

            if (rol !== 'alumno' || texto.length < 3) {
                boxSugerencias.style.display = 'none';
                return;
            }

            timerNom = setTimeout(() => {
                fetch('buscar_matricula_escolar.php?q=' + encodeURIComponent(texto))
                    .then(res => res.json())
                    .then(data => {
                        boxSugerencias.innerHTML = '';
                        if (data.resultados && data.resultados.length > 0) {
                            data.resultados.forEach(alumna => {
                                const item = document.createElement('div');
                                item.style.padding = '8px 12px';
                                item.style.cursor = 'pointer';
                                item.style.borderBottom = '1px solid #F1F5F9';
                                item.style.fontSize = '13px';
                                item.innerHTML = `<strong>${alumna.nombre} ${alumna.apellido_paterno} ${alumna.apellido_materno || ''}</strong><br><small style="color:#0F4C81;">Matrícula: ${alumna.matricula_escolar} | Gen: ${alumna.generacion || 'N/A'}</small>`;
                                
                                item.addEventListener('click', () => {
                                    document.getElementById('input_matricula_escolar').value = alumna.matricula_escolar || '';
                                    document.getElementById('input_nombre').value = alumna.nombre || '';
                                    document.getElementById('input_ap_paterno').value = alumna.apellido_paterno || '';
                                    document.getElementById('input_ap_materno').value = alumna.apellido_materno || '';
                                    document.getElementById('input_generacion').value = alumna.generacion || '';
                                    estadoBusqueda.style.color = '#15803D';
                                    estadoBusqueda.textContent = '✅ Alumna seleccionada (Matrícula: ' + alumna.matricula_escolar + ')';
                                    boxSugerencias.style.display = 'none';
                                });
                                boxSugerencias.appendChild(item);
                            });
                            boxSugerencias.style.display = 'block';
                        } else {
                            boxSugerencias.style.display = 'none';
                        }
                    })
                    .catch(err => console.error('Error:', err));
            }, 250);
        });

        document.addEventListener('click', function (e) {
            if (!inputNombre.contains(e.target) && !boxSugerencias.contains(e.target)) {
                boxSugerencias.style.display = 'none';
            }
        });
    }
    </script>
</body>
</html>
