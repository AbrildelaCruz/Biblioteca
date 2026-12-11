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

$registros_por_pagina = 10;
$pagina_actual = isset($_GET['pagina']) ? filter_input(INPUT_GET, 'pagina', FILTER_VALIDATE_INT) : 1;
if (!$pagina_actual || $pagina_actual < 1) {
    $pagina_actual = 1;
}
$desplazamiento = ($pagina_actual - 1) * $registros_por_pagina;

$total_registros = $conexion->query("SELECT COUNT(*) AS total FROM profesores")->fetch_assoc()['total'] ?? 0;
$total_paginas = ceil($total_registros / $registros_por_pagina);

$stmt = $conexion->prepare("SELECT * FROM profesores ORDER BY id_profesores ASC LIMIT ? OFFSET ?");
$stmt->bind_param("ii", $registros_por_pagina, $desplazamiento);
$stmt->execute();
$resultado = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profesores Registrados - Biblioteca Sullivan</title>
    <link rel="stylesheet" href="style.css?v=<?php echo time(); ?>">
    <link rel="icon" type="image/png" href="logobiblioteca.png">
</head>
<body class="body2 fondo-biblioteca3">

    <?php if ($mensaje !== ''): ?>
        <div class="alerta <?php echo $tipoMensaje; ?>"
            style="padding: 12px; margin: 20px auto; max-width: 700px; text-align: center; border-radius: 8px; font-weight: bold; background-color: <?php echo $tipoMensaje === 'exito' ? '#d4edda' : '#f8d7da'; ?>; color: <?php echo $tipoMensaje === 'exito' ? '#155724' : '#721c24'; ?>;">
            <?php echo $mensaje; ?>
        </div>
    <?php endif; ?>

     <div class="tarjeta-encabezado">
        <h2>👨‍🏫 Profesores Registrados en el Sistema</h2>
        <p>Directorio docente y academias asignadas en Biblioteca Sullivan.</p>
    </div>
        
    <div class="contenedor-busqueda" style="margin: 20px auto; max-width: 600px; text-align: center;">
        <input type="text" id="buscar-tabla-prof" class="input-busqueda" placeholder="🔍 Buscar por matrícula (DOC-26-001), nombre o academia..." onkeyup="buscarGlobalProfesores()">
    </div>

    <div class="tabla-responsiva" style="max-width: 1150px;">
        <table class="tabla-datos">
            <thead>
                <tr>
                    <th style="text-align: center;">N°</th>
                    <th>Matrícula</th>
                    <th>Nombre Completo</th>
                    <th>Academia / Materia(s)</th>
                    <th style="text-align: center;">Acciones</th>
                </tr>
            </thead>
            <tbody id="tabla-cuerpo-profesores">
                <?php if ($resultado && $resultado->num_rows > 0):
                    $num = $desplazamiento + 1;
                    while ($fila = $resultado->fetch_assoc()):
                        $id_actual = (int)$fila['id_profesores'];
                        $mat = htmlspecialchars($fila['Matricula'] ?? 'Sin matrícula');
                        $nombre_completo = trim(implode(' ', array_filter([
                            $fila['Nombre'] ?? '',
                            $fila['Apellido_Paterno'] ?? '',
                            $fila['Apellido_Materno'] ?? ''
                        ])));
                        $materias_docente = $fila['Materia'] ?? '-';
                        ?>
                        <tr>
                            <td style="font-weight: bold; text-align: center;"><?php echo $num; ?></td>
                            <td><span style="padding: 4px 10px; background: #EFF6FF; color: #0F4C81; border-radius: 12px; font-weight: bold; font-size: 12px; white-space: nowrap;"><?php echo $mat; ?></span></td>
                            <td><b><?php echo htmlspecialchars($nombre_completo); ?></b></td>
                            <td><span style="color: #0F4C81; font-weight: 500;"><?php echo htmlspecialchars($materias_docente); ?></span></td>
                            <td style="text-align: center;">
                                <a href="registrar_usuario.php?editar_rol=profesor&editar_id=<?php echo $id_actual; ?>" class="btn-editar">✏️ Editar</a>
                                <a href="registrar_usuario.php?eliminar_rol=profesor&eliminar_id=<?php echo $id_actual; ?>" class="btn-eliminar" onclick="return confirm('¿Seguro que deseas eliminar este profesor?');">🗑️ Eliminar</a>
                            </td>
                        </tr>
                        <?php $num++;
                    endwhile;
                else: ?>
                    <tr><td colspan="5" style="text-align: center;">No hay profesores registrados actualmente.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($total_paginas > 1): ?>
        <div class="paginador">
            <a href="?pagina=<?php echo $pagina_actual - 1; ?>" class="<?php echo ($pagina_actual <= 1) ? 'deshabilitado' : ''; ?>">« Anterior</a>
            <?php for ($i = 1; $i <= $total_paginas; $i++): ?>
                <a href="?pagina=<?php echo $i; ?>" class="<?php echo ($pagina_actual == $i) ? 'activa' : ''; ?>"><?php echo $i; ?></a>
            <?php endfor; ?>
            <a href="?pagina=<?php echo $pagina_actual + 1; ?>" class="<?php echo ($pagina_actual >= $total_paginas) ? 'deshabilitado' : ''; ?>">Siguiente »</a>
        </div>
    <?php endif; ?>

    <div style="text-align: center; margin-bottom: 40px;">
       <a href="registrar_usuario.php" style="display: inline-block; padding: 12px 24px; background-color: #2A9D8F; color: white; text-decoration: none; border-radius: 6px; font-weight: bold;">➕ Registrar Nuevo Profesor</a>
    </div>

    <div class="z1">
        <a class="z2" href="registrar_usuario.php">REGRESAR</a>
    </div>

    <script>
    function buscarGlobalProfesores() {
        const query = document.getElementById('buscar-tabla-prof').value;
        const cuerpoTabla = document.getElementById('tabla-cuerpo-profesores');
        const paginacionUI = document.querySelector('.paginador');

        if (paginacionUI) {
            paginacionUI.style.display = (query.trim() !== "") ? 'none' : 'flex';
        }

        fetch('buscar_profesores_global.php?query=' + encodeURIComponent(query))
            .then(response => response.text())
            .then(htmlFilas => {
                cuerpoTabla.innerHTML = htmlFilas;
            })
            .catch(error => console.error('Error en la búsqueda de profesores:', error));
    }
    </script>
</body>
</html>