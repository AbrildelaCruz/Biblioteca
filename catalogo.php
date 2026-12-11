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

$categorias_disponibles = [
    'Novela y Narrativa',
    'Cuento y Relato',
    'Poesía',
    'Teatro y Dramaturgia',
    'Historia y Biografía',
    'Filosofía y Ciencia',
    'Aventuras y Juvenil'
];

$modo_editar = false;
$id_libro = '';
$titulo = '';
$autor = '';
$categoria = 'Novela y Narrativa';
$encabezamiento_de_materia = '';
$editorial = '';
$isbn = '';
$ano = '';
$clasificacion = '';
$pais = '';
$idioma = 'Español';
$descripcion = '';
$ejemplares_totales = 1;
$ejemplares_disponibles = 1;
$ejemplares_prestados = 0;

// 1. DETECTAR MODO EDICIÓN (acepta ?editar_id= y ?editar=)
$id_editar = filter_input(INPUT_GET, 'editar_id', FILTER_VALIDATE_INT);
if (!$id_editar) {
    $id_editar = filter_input(INPUT_GET, 'editar', FILTER_VALIDATE_INT);
}

if ($id_editar) {
    $stmt_buscar = $conexion->prepare('SELECT * FROM libros WHERE id_libro = ?');
    $stmt_buscar->bind_param('i', $id_editar);
    $stmt_buscar->execute();
    $resultado_buscar = $stmt_buscar->get_result();
    if ($libro_data = $resultado_buscar->fetch_assoc()) {
        $modo_editar = true;
        $id_libro = $libro_data['id_libro'];
        $titulo = $libro_data['Titulo'];
        $autor = $libro_data['Autor'];
        $categoria = $libro_data['Categoria'] ?? 'Novela y Narrativa';
        $encabezamiento_de_materia = $libro_data['Encabezamiento de Materia'] ?? '';
        $editorial = $libro_data['Editorial'] ?? '';
        $isbn = $libro_data['ISBN'] ?? '';
        $ano = $libro_data['ano'] ?? '';
        $clasificacion = $libro_data['Clasificación'] ?? $libro_data['clasificacion'] ?? '';
        $pais = $libro_data['País'] ?? $libro_data['Pais'] ?? '';
        $idioma = $libro_data['Idioma'] ?? 'Español';
        $descripcion = $libro_data['Descripción'] ?? $libro_data['descripcion'] ?? '';
        $ejemplares_totales = intval($libro_data['Ejemplares_totales'] ?? 1);
        $ejemplares_disponibles = intval($libro_data['Ejemplares_disponibles'] ?? $ejemplares_totales);
        $ejemplares_prestados = intval($libro_data['Ejemplares_prestados'] ?? 0);
    }
    $stmt_buscar->close();
}

// 2. PROCESAR REGISTRO O ACTUALIZACIÓN (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_libro_post = filter_input(INPUT_POST, 'id_libro', FILTER_VALIDATE_INT);
    $titulo = trim($_POST['Titulo'] ?? '');
    $autor = trim($_POST['Autor'] ?? '');
    $categoria = trim($_POST['Categoria'] ?? 'Novela y Narrativa');
    $encabezamiento = trim($_POST['Encabezamiento_de_Materia'] ?? '');
    $editorial = trim($_POST['Editorial'] ?? '');
    $isbn = trim($_POST['ISBN'] ?? '');
    $ano = intval($_POST['ano'] ?? 0);
    $clasificacion = trim($_POST['clasificacion'] ?? '');
    $pais = trim($_POST['Pais'] ?? '');
    $idioma = trim($_POST['Idioma'] ?? 'Español');
    $descripcion = trim($_POST['descripcion'] ?? '');
    $nuevos_totales = intval($_POST['Ejemplares_totales'] ?? 1);

    if ($titulo === '' || $autor === '' || $nuevos_totales < 1) {
        $_SESSION['mensaje'] = '⚠️ Título, Autor y Ejemplares Totales (mínimo 1) son obligatorios.';
        $_SESSION['tipoMensaje'] = 'error';
        header("Location: " . ($id_libro_post ? "catalogo.php?editar_id=$id_libro_post" : "catalogo.php"));
        exit();
    }

    if ($id_libro_post) {
        // VALIDACIÓN EN MODO ACTUALIZAR: Evitar duplicar otro libro distinto
        $stmt_dup = $conexion->prepare("SELECT id_libro FROM libros WHERE LOWER(TRIM(Titulo)) = LOWER(?) AND LOWER(TRIM(Autor)) = LOWER(?) AND id_libro != ?");
        $stmt_dup->bind_param("ssi", $titulo, $autor, $id_libro_post);
        $stmt_dup->execute();
        if ($stmt_dup->get_result()->num_rows > 0) {
            $stmt_dup->close();
            $_SESSION['mensaje'] = "⚠️ Ya existe otro libro registrado con el título '$titulo' y autor '$autor'.";
            $_SESSION['tipoMensaje'] = 'error';
            header("Location: catalogo.php?editar_id=$id_libro_post");
            exit();
        }
        $stmt_dup->close();

        // Consultar ejemplares prestados reales
        $stmt_act = $conexion->prepare("SELECT Ejemplares_totales, Ejemplares_disponibles, Ejemplares_prestados FROM libros WHERE id_libro = ?");
        $stmt_act->bind_param("i", $id_libro_post);
        $stmt_act->execute();
        $datos_act = $stmt_act->get_result()->fetch_assoc();
        $stmt_act->close();

        $prestados_actuales = intval($datos_act['Ejemplares_prestados'] ?? 0);
        $diferencia_real = max(0, intval($datos_act['Ejemplares_totales']) - intval($datos_act['Ejemplares_disponibles']));
        $comprometidos = max($prestados_actuales, $diferencia_real);

        if ($nuevos_totales < $comprometidos) {
            $_SESSION['mensaje'] = "❌ No puedes poner $nuevos_totales ejemplares totales porque actualmente hay $comprometidos prestados o apartados.";
            $_SESSION['tipoMensaje'] = 'error';
            header("Location: catalogo.php?editar_id=$id_libro_post");
            exit();
        }

        $nuevos_disponibles = $nuevos_totales - $comprometidos;

        try {
            $sql_upd = "UPDATE libros SET 
                        Titulo = ?, Autor = ?, Categoria = ?, Editorial = ?, ISBN = ?, 
                        ano = ?, `País` = ?, Idioma = ?, `Descripción` = ?, 
                        `Encabezamiento de Materia` = ?, `Clasificación` = ?, 
                        Ejemplares_totales = ?, Ejemplares_disponibles = ?, Ejemplares_prestados = ?
                        WHERE id_libro = ?";
            $stmt = $conexion->prepare($sql_upd);
            $stmt->bind_param(
                "sssssisssssiiii",
                $titulo, $autor, $categoria, $editorial, $isbn,
                $ano, $pais, $idioma, $descripcion,
                $encabezamiento, $clasificacion,
                $nuevos_totales, $nuevos_disponibles, $comprometidos, $id_libro_post
            );

            if ($stmt && $stmt->execute()) {
                $_SESSION['mensaje'] = "✅ Libro actualizado: $nuevos_totales totales ($nuevos_disponibles disponibles en estantería y $comprometidos prestados).";
                $_SESSION['tipoMensaje'] = 'exito';
                $stmt->close();
            } else {
                $_SESSION['mensaje'] = 'Error al actualizar: ' . $conexion->error;
                $_SESSION['tipoMensaje'] = 'error';
            }
        } catch (mysqli_sql_exception $e) {
            $_SESSION['mensaje'] = ($e->getCode() == 1062)
                ? "⚠️ Error de duplicado: ese ISBN o libro ya existe en otro registro."
                : "Error al actualizar: " . $e->getMessage();
            $_SESSION['tipoMensaje'] = 'error';
        }

        header("Location: ver_catalogo.php");
        exit();

    } else {
        // MODO INSERTAR NUEVO LIBRO: Verificar primero si ya existe
        $stmt_verificar = $conexion->prepare("SELECT id_libro, Titulo, Ejemplares_totales FROM libros WHERE LOWER(TRIM(Titulo)) = LOWER(?) AND LOWER(TRIM(Autor)) = LOWER(?)");
        $stmt_verificar->bind_param("ss", $titulo, $autor);
        $stmt_verificar->execute();
        $res_verificar = $stmt_verificar->get_result();

        if ($libro_existente = $res_verificar->fetch_assoc()) {
            $stmt_verificar->close();
            $id_existente = $libro_existente['id_libro'];
            $totales_actuales = $libro_existente['Ejemplares_totales'];

            $_SESSION['mensaje'] = "⚠️ El libro «{$libro_existente['Titulo']}» de $autor ya está registrado (tiene $totales_actuales ejemplares). Ajusta su cantidad aquí.";
            $_SESSION['tipoMensaje'] = 'error';
            header("Location: catalogo.php?editar_id=" . $id_existente);
            exit();
        }
        $stmt_verificar->close();

        try {
            $sql_ins = "INSERT INTO libros 
                        (Titulo, Autor, Categoria, Editorial, ISBN, ano, `País`, Idioma, `Descripción`, `Encabezamiento de Materia`, `Clasificación`, Ejemplares_totales, Ejemplares_disponibles, Ejemplares_prestados) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)";
            $stmt = $conexion->prepare($sql_ins);
            $stmt->bind_param(
                "sssssisssssii",
                $titulo, $autor, $categoria, $editorial, $isbn,
                $ano, $pais, $idioma, $descripcion,
                $encabezamiento, $clasificacion,
                $nuevos_totales, $nuevos_totales
            );

            if ($stmt && $stmt->execute()) {
                $_SESSION['mensaje'] = "🎉 ¡Libro registrado exitosamente en la categoría '$categoria'!";
                $_SESSION['tipoMensaje'] = 'exito';
                $stmt->close();
            } else {
                $_SESSION['mensaje'] = 'Error al registrar en la base de datos: ' . $conexion->error;
                $_SESSION['tipoMensaje'] = 'error';
            }
        } catch (mysqli_sql_exception $e) {
            $_SESSION['mensaje'] = ($e->getCode() == 1062)
                ? "⚠️ Este libro o ISBN ya se encuentra registrado en el catálogo."
                : "Error al registrar en la base de datos: " . $e->getMessage();
            $_SESSION['tipoMensaje'] = 'error';
        }

        header("Location: ver_catalogo.php");
        exit();
    }
}

// 3. PROCESAR BORRADO
if (isset($_GET['eliminar_id'])) {
    $id_a_borrar = filter_input(INPUT_GET, 'eliminar_id', FILTER_VALIDATE_INT);
    if ($id_a_borrar) {
        $stmt_borrar = $conexion->prepare('DELETE FROM libros WHERE id_libro = ?');
        if ($stmt_borrar) {
            $stmt_borrar->bind_param('i', $id_a_borrar);
            if ($stmt_borrar->execute()) {
                $_SESSION['mensaje'] = 'Libro eliminado del catálogo correctamente.';
                $_SESSION['tipoMensaje'] = 'exito';
            } else {
                $_SESSION['mensaje'] = 'Error al eliminar del catálogo (verifica que no tenga préstamos activos).';
                $_SESSION['tipoMensaje'] = 'error';
            }
            $stmt_borrar->close();
        }
    }
    header("Location: ver_catalogo.php");
    exit();
}

$comprometidos_ui = max($ejemplares_prestados, max(0, $ejemplares_totales - $ejemplares_disponibles));
$minimo_permitido = $modo_editar ? max(1, $comprometidos_ui) : 1;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $modo_editar ? 'Ficha de Edición de Libro' : 'Registro Bibliográfico'; ?> - Biblioteca Sullivan</title>
    <link rel="stylesheet" href="style.css?v=<?php echo time(); ?>">
</head>
<body class="body2 catalogo-admin">
    <div class="z1"><a class="z2" href="registro.php">REGRESAR</a></div>

    <div class="tarjeta-encabezado">
        <h2><?php echo $modo_editar ? '🏛️ Ficha Bibliográfica y Control de Ejemplares' : '📚 Alta de Nuevo Título en Catálogo'; ?></h2>
        <p><?php echo $modo_editar ? 'Edición formal de metadatos, clasificación y existencias físicas en estantería.' : 'Registra los datos bibliográficos completos para incorporar una obra al acervo.'; ?></p>
    </div>

    <div class="ficha-bibliografica">
        <div class="ficha-cuerpo">
            <?php if (!empty($mensaje)): ?>
                <div class="alerta-form <?php echo $tipoMensaje === 'exito' ? 'alerta-exito' : 'alerta-error'; ?>">
                    <?php echo htmlspecialchars($mensaje); ?>
                </div>
            <?php endif; ?>

            <?php if ($modo_editar): ?>
                <div class="panel-inventario-edicion">
                    <div class="metrica-libro">
                        <span class="etiqueta">Inventario Total</span>
                        <span class="valor"><?php echo $ejemplares_totales; ?></span>
                    </div>
                    <div class="metrica-libro disponible">
                        <span class="etiqueta">En Estantería</span>
                        <span class="valor"><?php echo $ejemplares_disponibles; ?></span>
                    </div>
                    <div class="metrica-libro prestado">
                        <span class="etiqueta">Prestados / Apartados</span>
                        <span class="valor"><?php echo $comprometidos_ui; ?></span>
                    </div>
                </div>
            <?php endif; ?>

            <form action="catalogo.php" method="POST" class="form-grid-contents">
                <?php if ($modo_editar): ?>
                    <input type="hidden" name="id_libro" value="<?php echo htmlspecialchars($id_libro); ?>">
                <?php endif; ?>

                <div class="seccion-ficha">📖 1. Identificación de la Obra</div>

                <div class="grupo-campo">
                    <label for="input_Titulo">Título del Libro *</label>
                    <input type="text" id="input_Titulo" name="Titulo" value="<?php echo htmlspecialchars($titulo); ?>" required maxlength="255" placeholder="Ej. Cien años de soledad">
                </div>

                <div class="grupo-campo">
                    <label for="input_Autor">Autor(a) *</label>
                    <input type="text" id="input_Autor" name="Autor" value="<?php echo htmlspecialchars($autor); ?>" required maxlength="255" placeholder="Ej. Gabriel García Márquez">
                </div>

                <div class="grupo-campo">
                    <label for="input_Categoria">Categoría Literaria *</label>
                    <select id="input_Categoria" name="Categoria" required>
                        <?php foreach ($categorias_disponibles as $cat): ?>
                            <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo ($categoria === $cat) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cat); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="grupo-campo">
                    <label for="input_Materia">Encabezamiento de Materia</label>
                    <input type="text" id="input_Materia" name="Encabezamiento_de_Materia" value="<?php echo htmlspecialchars($encabezamiento_de_materia); ?>" maxlength="255" placeholder="Ej. Literatura latinoamericana">
                </div>

                <div class="seccion-ficha">🏷️ 2. Datos Editoriales y Clasificación</div>

                <div class="grupo-campo">
                    <label for="input_Editorial">Editorial</label>
                    <input type="text" id="input_Editorial" name="Editorial" value="<?php echo htmlspecialchars($editorial); ?>" maxlength="100" placeholder="Ej. Alfaguara / Porrúa">
                </div>

                <div class="grupo-campo">
                    <label for="input_ISBN">ISBN / Código de Barras</label>
                    <input type="text" id="input_ISBN" name="ISBN" value="<?php echo htmlspecialchars($isbn); ?>" maxlength="50" placeholder="Ej. 978-84-376-0494-7">
                </div>

                <div class="grupo-campo">
                    <label for="input_clasificacion">Clasificación (Dewey / Estante)</label>
                    <input type="text" id="input_clasificacion" name="clasificacion" value="<?php echo htmlspecialchars($clasificacion); ?>" maxlength="100" placeholder="Ej. 863.44 G216">
                </div>

                <div class="grupo-campo">
                    <label for="input_ano">Año de Publicación</label>
                    <input type="number" id="input_ano" name="ano" value="<?php echo htmlspecialchars($ano); ?>" min="0" max="9999" placeholder="Ej. 2018">
                </div>

                <div class="grupo-campo">
                    <label for="input_Pais">País de Edición</label>
                    <input type="text" id="input_Pais" name="Pais" value="<?php echo htmlspecialchars($pais); ?>" maxlength="50" placeholder="Ej. México">
                </div>

                <div class="grupo-campo">
                    <label for="input_Idioma">Idioma</label>
                    <input type="text" id="input_Idioma" name="Idioma" value="<?php echo htmlspecialchars($idioma); ?>" maxlength="50" placeholder="Ej. Español">
                </div>

                <div class="seccion-ficha">📦 3. Control de Existencias y Sinopsis</div>

                <div class="grupo-campo">
                    <label for="input_Ejemplares">Ejemplares Totales en Inventario *</label>
                    <div class="control-cantidad-formal">
                        <button type="button" class="btn-qty-formal" onclick="cambiarCantidad(-1, <?php echo $minimo_permitido; ?>)" title="Quitar ejemplar">−</button>
                        <input type="number" id="input_Ejemplares" name="Ejemplares_totales"
                               value="<?php echo htmlspecialchars($ejemplares_totales); ?>"
                               min="<?php echo $minimo_permitido; ?>" max="999" required>
                        <button type="button" class="btn-qty-formal" onclick="cambiarCantidad(1, <?php echo $minimo_permitido; ?>)" title="Agregar ejemplar">+</button>
                    </div>
                    <?php if ($modo_editar && $comprometidos_ui > 0): ?>
                        <small class="nota-minimo">
                            Mínimo permitido: <strong><?php echo $minimo_permitido; ?></strong> (ejemplares prestados o apartados).
                        </small>
                    <?php endif; ?>
                </div>

                <div class="grupo-campo ancho-completo">
                    <label for="input_descripcion">Sinopsis / Notas Bibliográficas</label>
                    <textarea id="input_descripcion" name="descripcion" rows="3" placeholder="Breve descripción del contenido, edición o estado físico del libro..."><?php echo htmlspecialchars($descripcion); ?></textarea>
                </div>

                <div class="ficha-acciones">
                    <a href="ver_catalogo.php" class="btn-secundario-formal">
                        ← Volver al Catálogo
                    </a>
                    <button type="submit" class="btn-guardar-formal">
                        <?php echo $modo_editar ? '💾 Guardar Cambios en Ficha' : '✅ Registrar Obra en Catálogo'; ?>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function cambiarCantidad(delta, minimo) {
            const input = document.getElementById('input_Ejemplares');
            let actual = parseInt(input.value, 10) || minimo;
            let nuevo = actual + delta;
            if (nuevo < minimo) {
                nuevo = minimo;
            }
            if (nuevo > 999) {
                nuevo = 999;
            }
            input.value = nuevo;
        }
    </script>
</body>
</html>