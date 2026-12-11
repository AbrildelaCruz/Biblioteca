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

$libros_res = $conexion->query("SELECT id_libro, Titulo, Autor, Categoria, Editorial, Ejemplares_disponibles, Ejemplares_prestados FROM libros ORDER BY Titulo ASC");

$categorias_disponibles = [
    'Novela y Narrativa',
    'Cuento y Relato',
    'Poesía',
    'Teatro y Dramaturgia',
    'Historia y Biografía',
    'Filosofía y Ciencia',
    'Aventuras y Juvenil'
];
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Catálogo - Biblioteca Sullivan</title>
    <link rel="stylesheet" href="style.css?v=<?php echo time(); ?>">
    <link rel="icon" type="image/png" href="logobiblioteca.png">
</head>
<body class="body2 scroll-catalogo">

<?php if ($mensaje !== ''): ?>
        <div class="alerta-catalogo <?php echo htmlspecialchars($tipoMensaje); ?>">
            <?php echo htmlspecialchars($mensaje); ?>
        </div>
    <?php endif; ?>

     <div class="tarjeta-encabezado">
    <h2>📖 Catálogo Interactivo de la Biblioteca</h2>
    <p>Explora los títulos por categoría literaria y consulta disponibilidad.</p>
</div>

    <!-- BOTONES DE CATEGORÍAS -->
    <div class="barra-categorias">
        <button type="button" class="btn-cat activa" onclick="seleccionarCategoria('', this)">📂 Todos</button>
        <?php foreach ($categorias_disponibles as $cat): ?>
            <button type="button" class="btn-cat" onclick="seleccionarCategoria('<?php echo $cat; ?>', this)">
                <?php echo $cat; ?>
            </button>
        <?php endforeach; ?>
    </div>

    <div class="contenedor-busqueda">
        <input type="text" id="buscar-libro" class="input-busqueda" placeholder="Buscar por título o autor..." onkeyup="filtrarCatalogo()">
        <div id="mensaje-vacio" class="mensaje-vacio-catalogo">
            ❌ No se encontraron libros que coincidan con la búsqueda.
        </div>
    </div>

    <!-- REJILLA DE LIBROS -->
    <div class="grid-catalogo">
        <?php if ($libros_res && $libros_res->num_rows > 0): ?>
            <?php while ($libro = $libros_res->fetch_assoc()):
                $idL = $libro['id_libro'];
                $es_disponible = ($libro['Ejemplares_disponibles'] > 0);
                $cat_libro = $libro['Categoria'] ?? 'Novela y Narrativa';
            ?>
            <div class="tarjeta-libro" data-categoria="<?php echo htmlspecialchars($cat_libro); ?>">
                <img class="logo-tarjeta-libro" src="logovilla.png" alt="Logo de la biblioteca">
                <div class="info-libro-completa">
                    <span class="etiqueta-cat-tarjeta">
                        <?php echo htmlspecialchars($cat_libro); ?>
                    </span>
                    <h3 class="titulo-libro"><?php echo htmlspecialchars($libro['Titulo']); ?></h3>
                    <p class="autor-libro"><b>Autor:</b> <?php echo htmlspecialchars($libro['Autor']); ?></p>
                    <p><b>Editorial:</b> <?php echo htmlspecialchars($libro['Editorial']); ?></p>
                    <p><b>En Estantería:</b> <?php echo $libro['Ejemplares_disponibles'] ?? 0; ?> copias</p>

                    <?php if ($es_disponible): ?>
                        <span class="semaforo disponible">🟢 Disponible</span>
                    <?php else: ?>
                        <span class="semaforo agotado">🔴 Todo Prestado / Apartado</span>
                    <?php endif; ?>
                </div>

               <?php if ($es_disponible): ?>
                    <div class="formulario-prestamo">
                        <form action="procesar_movimiento.php" method="POST" onsubmit="return validarUsuarioTarjeta(<?php echo $idL; ?>)" class="form-tarjeta-prestamo">
                            <input type="hidden" name="id_libro" value="<?php echo $idL; ?>">
                            <input type="hidden" name="id_alumno" id="hidden_al_<?php echo $idL; ?>" disabled>
                            <input type="hidden" name="id_profesor" id="hidden_prof_<?php echo $idL; ?>" disabled>

                            <select name="tipo_usuario" id="rol_<?php echo $idL; ?>" required onchange="prepararBuscadorTarjeta(<?php echo $idL; ?>)" class="select-rol-tarjeta">
                                <option value="">¿Quién solicita?</option>
                                <option value="alumno">Alumno</option>
                                <option value="profesor">Profesor</option>
                            </select>

                            <div class="buscador-usuario-tarjeta oculto-inicio" id="wrap_user_<?php echo $idL; ?>">
                                <div class="fila-input-busqueda">
                                    <input type="text" id="input_user_<?php echo $idL; ?>" class="input-user-catalogo"
                                           placeholder="Escribe nombre o matrícula..." autocomplete="off"
                                           oninput="buscarUsuarioTarjeta(<?php echo $idL; ?>)">
                                    <button type="button" id="btn_limpiar_<?php echo $idL; ?>" class="btn-limpiar-user oculto-inicio" onclick="limpiarUsuarioTarjeta(<?php echo $idL; ?>)" title="Cambiar usuario">✕</button>
                                </div>
                                <div class="sugerencias-user-catalogo" id="sug_user_<?php echo $idL; ?>"></div>
                            </div>

                            <div class="botones-tarjeta-accion">
                                <button type="submit" name="accion" value="prestar" class="btn-tarjeta-prestar">Prestar</button>
                                <button type="submit" name="accion" value="apartar" class="btn-tarjeta-apartar">Apartar</button>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
            <?php endwhile; ?>
        <?php else: ?>
            <p class="texto-inventario-vacio">No hay libros registrados en el inventario.</p>
        <?php endif; ?>
    </div>

    <!-- CONTENEDOR DEL PAGINADOR -->
    <div class="paginador paginador-catalogo" id="paginador-interactivo"></div>
    <div class="z1">
        <a class="z2" href="registro.php">REGRESAR</a>
    </div>

    <script>
        let categoriaSeleccionada = '';
        let paginaActual = 1;
        const librosPorPagina = 6;
        let tarjetasFiltradas = [];
        const temporizadoresBusqueda = {};

        function prepararBuscadorTarjeta(idLibro) {
            const rol = document.getElementById('rol_' + idLibro).value;
            const wrap = document.getElementById('wrap_user_' + idLibro);
            const input = document.getElementById('input_user_' + idLibro);

            limpiarUsuarioTarjeta(idLibro);

            if (rol === 'alumno' || rol === 'profesor') {
                wrap.style.display = 'block';
                input.placeholder = (rol === 'alumno')
                    ? 'Matrícula sistema, escolar o nombre...'
                    : 'Matrícula (DOC-26-...) o nombre...';
                input.focus();
            } else {
                wrap.style.display = 'none';
            }
        }

        function buscarUsuarioTarjeta(idLibro) {
            clearTimeout(temporizadoresBusqueda[idLibro]);
            const rol = document.getElementById('rol_' + idLibro).value;
            const q = document.getElementById('input_user_' + idLibro).value.trim();
            const cajaSug = document.getElementById('sug_user_' + idLibro);

            if (rol === '' || q === '') {
                cajaSug.style.display = 'none';
                cajaSug.innerHTML = '';
                return;
            }

            temporizadoresBusqueda[idLibro] = setTimeout(() => {
                fetch('buscar_usuario.php?tipo=' + encodeURIComponent(rol) + '&q=' + encodeURIComponent(q))
                    .then(res => res.json())
                    .then(datos => {
                        cajaSug.innerHTML = '';
                        if (datos.length > 0) {
                            datos.forEach(item => {
                                const div = document.createElement('div');
                                div.className = 'item-sug-user';
                                if (rol === 'alumno') {
                                    const esc = item.matricula_escolar ? ` | Esc: ${item.matricula_escolar}` : '';
                                    div.innerHTML = `<strong>[${item.matricula}${esc}]</strong> ${item.nombre} <small>(Grupo: ${item.grupo})</small>`;
                                } else {
                                    div.innerHTML = `<strong>[${item.matricula}]</strong> ${item.nombre} <small>(${item.materia})</small>`;
                                }
                                div.onclick = () => seleccionarUsuarioTarjeta(idLibro, rol, item);
                                cajaSug.appendChild(div);
                            });
                        } else {
                            cajaSug.innerHTML = `<div class="item-sug-user sin-resultados">❌ No se encontró ningún ${rol}.</div>`;
                        }
                        cajaSug.style.display = 'block';
                    })
                    .catch(err => console.error('Error buscando usuario:', err));
            }, 220);
        }

        function seleccionarUsuarioTarjeta(idLibro, rol, item) {
            const input = document.getElementById('input_user_' + idLibro);
            const escTexto = (rol === 'alumno' && item.matricula_escolar) ? ` | Esc: ${item.matricula_escolar}` : '';
            input.value = `[${item.matricula}${escTexto}] ${item.nombre}`;
            input.readOnly = true;

            document.getElementById('btn_limpiar_' + idLibro).style.display = 'inline-block';
            document.getElementById('sug_user_' + idLibro).style.display = 'none';

            const hiddenAl = document.getElementById('hidden_al_' + idLibro);
            const hiddenProf = document.getElementById('hidden_prof_' + idLibro);

            if (rol === 'alumno') {
                hiddenAl.value = item.id;
                hiddenAl.disabled = false;
                hiddenProf.disabled = true;
            } else {
                hiddenProf.value = item.id;
                hiddenProf.disabled = false;
                hiddenAl.disabled = true;
            }
        }

        function limpiarUsuarioTarjeta(idLibro) {
            const input = document.getElementById('input_user_' + idLibro);
            input.value = '';
            input.readOnly = false;
            document.getElementById('btn_limpiar_' + idLibro).style.display = 'none';
            document.getElementById('sug_user_' + idLibro).style.display = 'none';
            document.getElementById('hidden_al_' + idLibro).disabled = true;
            document.getElementById('hidden_prof_' + idLibro).disabled = true;
        }

        function validarUsuarioTarjeta(idLibro) {
            const hiddenAl = document.getElementById('hidden_al_' + idLibro);
            const hiddenProf = document.getElementById('hidden_prof_' + idLibro);
            if (hiddenAl.disabled && hiddenProf.disabled) {
                alert('⚠️ Por favor busca y selecciona un Alumno o Profesor de la lista antes de continuar.');
                return false;
            }
            return true;
        }

        function seleccionarCategoria(categoria, boton) {
            categoriaSeleccionada = categoria;
            document.querySelectorAll('.btn-cat').forEach(btn => btn.classList.remove('activa'));
            boton.classList.add('activa');
            filtrarCatalogo();
        }

        function filtrarCatalogo() {
            const filtro = document.getElementById('buscar-libro').value.toLowerCase().trim();
            const todasLasTarjetas = Array.from(document.getElementsByClassName('tarjeta-libro'));
            const mensajeVacio = document.getElementById('mensaje-vacio');

            tarjetasFiltradas = [];

            todasLasTarjetas.forEach(tarjeta => {
                const tituloElemento = tarjeta.querySelector('.titulo-libro');
                const autorElemento = tarjeta.querySelector('.autor-libro');
                const catTarjeta = tarjeta.getAttribute('data-categoria');

                const textoTitulo = tituloElemento ? tituloElemento.textContent.toLowerCase() : '';
                const textoAutor = autorElemento ? autorElemento.textContent.toLowerCase() : '';

                const coincideTexto = (textoTitulo.includes(filtro) || textoAutor.includes(filtro));
                const coincideCat = (categoriaSeleccionada === '' || catTarjeta === categoriaSeleccionada);

                if (coincideTexto && coincideCat) {
                    tarjetasFiltradas.push(tarjeta);
                }
                tarjeta.style.setProperty('display', 'none', 'important');
            });

            if (tarjetasFiltradas.length === 0) {
                mensajeVacio.style.setProperty('display', 'block', 'important');
            } else {
                mensajeVacio.style.setProperty('display', 'none', 'important');
            }

            paginaActual = 1;
            renderizarPagina();
        }

        function renderizarPagina() {
            const totalPaginas = Math.ceil(tarjetasFiltradas.length / librosPorPagina);
            const inicio = (paginaActual - 1) * librosPorPagina;
            const fin = inicio + librosPorPagina;

            document.querySelectorAll('.tarjeta-libro').forEach(t => {
                t.style.setProperty('display', 'none', 'important');
            });

            tarjetasFiltradas.slice(inicio, fin).forEach(tarjeta => {
                tarjeta.style.setProperty('display', 'block', 'important');
            });

            generarBotonesPaginador(totalPaginas);
        }

        function generarBotonesPaginador(totalPaginas) {
            const contenedor = document.getElementById('paginador-interactivo');
            contenedor.innerHTML = '';

            if (totalPaginas <= 1) return;

            const crearBoton = (texto, paginaDestino, esActiva = false, deshabilitado = false) => {
                const btn = document.createElement('a');
                btn.href = '#';
                btn.textContent = texto;
                if (esActiva) btn.classList.add('activa');
                if (deshabilitado) btn.classList.add('deshabilitado');
                btn.onclick = (e) => {
                    e.preventDefault();
                    if (!deshabilitado && paginaActual !== paginaDestino) {
                        paginaActual = paginaDestino;
                        renderizarPagina();
                        desplazarAlCatalogo();
                    }
                };
                return btn;
            };

            const crearPuntos = () => {
                const span = document.createElement('span');
                span.className = 'paginador-puntos';
                span.textContent = '...';
                return span;
            };

            contenedor.appendChild(crearBoton('« Anterior', paginaActual - 1, false, paginaActual === 1));

            if (paginaActual > 3) {
                contenedor.appendChild(crearBoton('1', 1, paginaActual === 1));
                if (paginaActual > 4) {
                    contenedor.appendChild(crearPuntos());
                }
            }

            const inicioRango = Math.max(1, paginaActual - 2);
            const finRango = Math.min(totalPaginas, paginaActual + 2);

            for (let i = inicioRango; i <= finRango; i++) {
                contenedor.appendChild(crearBoton(i, i, i === paginaActual));
            }

            if (paginaActual < totalPaginas - 2) {
                if (paginaActual < totalPaginas - 3) {
                    contenedor.appendChild(crearPuntos());
                }
                contenedor.appendChild(crearBoton(totalPaginas, totalPaginas, paginaActual === totalPaginas));
            }
             contenedor.appendChild(crearBoton('Siguiente »', paginaActual + 1, false, paginaActual === totalPaginas));
        }

        function desplazarAlCatalogo() {
            const buscador = document.getElementById('buscar-libro');
            if (buscador) {
                buscador.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', filtrarCatalogo);
        } else {
            filtrarCatalogo();
        }
    </script>
</body>
</html>