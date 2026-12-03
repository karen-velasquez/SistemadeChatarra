 <!-- Vendor JS Files -->
 <script src="{{ asset('assets/vendor/apexcharts/apexcharts.min.js')}}"></script>
 <script src="{{ asset('assets/vendor/bootstrap/js/bootstrap.bundle.min.js')}}"></script>
 <script src="{{ asset('assets/vendor/chart.js/chart.umd.js')}}"></script>
 <script src="{{ asset('assets/vendor/echarts/echarts.min.js')}}"></script>
 <script src="{{ asset('assets/vendor/quill/quill.min.js')}}"></script>
 <script src="{{ asset('assets/vendor/tinymce/tinymce.min.js')}}"></script>
 <script src="{{ asset('assets/vendor/php-email-form/validate.js')}}"></script>

 <!-- Template Main JS File -->
 <script src="{{ asset('assets/js/main.js')}}"></script>
 <script src="{{ asset('assets/vendor/datatables/dataTables.min.js')}}"></script>
 <script src="{{ asset('assets/vendor/sweetalert2/sweetalert2.all.min.js')}}"></script>
 <script src="{{ asset('assets/vendor/select2/select2.min.js')}}"></script>
<script src="{{ asset('assets/js/forms/verContrasenia.js') }}"></script>

 <script>
    
  // Función para mover el scroll
  function scrollToActiveMenu() {
    var activeMenuItem = $('#sidebar .active');
    if (activeMenuItem.length) {
      var menuSection = $('#sidebar');
      var menuSectionPosition = menuSection.offset().top;
      var activeMenuItemPosition = activeMenuItem.offset().top;
      $('.sidebar').animate({
        scrollTop: activeMenuItemPosition - menuSectionPosition - 100
      }, 100);
    }
    else{
        var activeMenuItem = $('#sidebar .menu-activo');
        if (activeMenuItem.length) {
            var menuSection = $('#sidebar');
            var menuSectionPosition = menuSection.offset().top;
            var activeMenuItemPosition = activeMenuItem.offset().top;
            $('.sidebar').animate({
                scrollTop: activeMenuItemPosition - menuSectionPosition - 100
            }, 100);
        }
    }
  }

  // Llamar a la función después de cargar la página
  scrollToActiveMenu();

  // Llamar a la función después de hacer clic en un enlace del menú
  $('#sidebar .menu-activo').on('click', function() {
    setTimeout(scrollToActiveMenu, 500);
  });
  $('#sidebar .active').on('click', function() {
    setTimeout(scrollToActiveMenu, 500);
  });


 </script>
 @include('sweetalert::alert')
 @yield('scripts')

<script>
(function () {
    document.querySelectorAll('[data-sidebar-target]').forEach(function(toggle) {
        toggle.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();

            var targetId = toggle.getAttribute('data-sidebar-target');
            var target   = document.getElementById(targetId);
            if (!target) return;

            var isOpen = target.classList.contains('submenu-open');

            // Cerrar todos
            document.querySelectorAll('.sidebar-submenu').forEach(function(el) {
                el.classList.remove('submenu-open');
            });
            document.querySelectorAll('[data-sidebar-target]').forEach(function(l) {
                l.classList.add('collapsed');
            });

            // Si estaba cerrado, abrir
            if (!isOpen) {
                target.classList.add('submenu-open');
                toggle.classList.remove('collapsed');
            }
        });
    });
}());
</script>

<!-- ===================== Aviso de sesión por expirar ===================== -->
<script>
(function () {
    // Mismo valor que SESSION_LIFETIME (minutos) en el backend — ver config/session.php.
    // Si se cambia allá, hay que actualizar este número también.
    var SESSION_LIFETIME_MIN = {{ config('session.lifetime') }};
    var AVISO_ANTES_SEG = 120; // mostrar el aviso 2 minutos antes de expirar
    var avisoMostrado = false;
    var intervaloCuentaRegresiva = null;

    function segundosRestantes() {
        var vidaMs = SESSION_LIFETIME_MIN * 60 * 1000;
        var transcurridoMs = Date.now() - window._sesionInicioActividad;
        return Math.max(0, Math.round((vidaMs - transcurridoMs) / 1000));
    }

    function reiniciarContador() {
        window._sesionInicioActividad = Date.now();
        // Solo se cierra el aviso de sesión: al cargar la página este contador se
        // reinicia y cerraba cualquier otro mensaje (ej. "Pagos registrados") al instante.
        if (avisoMostrado && typeof Swal !== 'undefined' && Swal.isVisible()) {
            Swal.close();
        }
        avisoMostrado = false;
        if (intervaloCuentaRegresiva) {
            clearInterval(intervaloCuentaRegresiva);
            intervaloCuentaRegresiva = null;
        }
    }

    function extenderSesion() {
        fetch('{{ route('ping') }}', {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then(function (r) {
                if (!r.ok) throw new Error('No se pudo renovar la sesión');
                reiniciarContador();
            })
            .catch(function () {
                Swal.fire('Error', 'No se pudo renovar la sesión. Es posible que ya haya expirado.', 'error');
            });
    }

    function mostrarAvisoExpiracion() {
        if (avisoMostrado || typeof Swal === 'undefined') return;
        avisoMostrado = true;

        var segundos = segundosRestantes();

        Swal.fire({
            title: 'Tu sesión está por expirar',
            html: 'Por inactividad, tu sesión se cerrará en <strong><span id="sesion_contador">' + segundos + '</span></strong> segundos.<br>¿Deseas seguir conectado?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Seguir conectado',
            cancelButtonText: 'Cerrar sesión',
            allowOutsideClick: false,
            allowEscapeKey: false,
            didOpen: function () {
                intervaloCuentaRegresiva = setInterval(function () {
                    var restantes = segundosRestantes();
                    var el = document.getElementById('sesion_contador');
                    if (el) el.textContent = restantes;
                    if (restantes <= 0) {
                        clearInterval(intervaloCuentaRegresiva);
                        Swal.close();
                        window.location.reload();
                    }
                }, 1000);
            },
            willClose: function () {
                if (intervaloCuentaRegresiva) {
                    clearInterval(intervaloCuentaRegresiva);
                    intervaloCuentaRegresiva = null;
                }
            },
        }).then(function (result) {
            if (result.isConfirmed) {
                extenderSesion();
            } else if (result.dismiss === Swal.DismissReason.cancel) {
                // logout es POST (Auth::routes() de laravel/ui), no un link GET.
                var form = document.createElement('form');
                form.method = 'POST';
                form.action = '{{ route('logout') }}';
                form.innerHTML = '@csrf';
                document.body.appendChild(form);
                form.submit();
            }
        });
    }

    reiniciarContador();

    setInterval(function () {
        var restantes = segundosRestantes();
        if (restantes <= AVISO_ANTES_SEG) {
            mostrarAvisoExpiracion();
        }
    }, 5000);
}());
</script>

<!-- ===================== Shepherd.js: Guías interactivas ===================== -->
<script src="https://cdn.jsdelivr.net/npm/shepherd.js@11.2.0/dist/js/shepherd.min.js"></script>
<script>
(function () {
    // Listener global: cualquier elemento con la clase .btn-iniciar-tour lanza un tour.
    // Los pasos se definen en el atributo data-steps (JSON) del propio botón,
    // con el formato { element, intro, position }. Un adaptador los traduce
    // al formato nativo de Shepherd.js (attachTo / text), por lo que las vistas
    // NO necesitan cambiar nada al migrar de Intro.js a Shepherd.js.

    function mapPosition(pos) {
        // Intro.js usa 'bottom'/'top'/'left'/'right'; Shepherd usa lo mismo,
        // pero 'auto'/sin posición se traduce a un valor por defecto.
        var validos = ['top', 'bottom', 'left', 'right'];
        return validos.indexOf(pos) !== -1 ? pos : 'bottom';
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.btn-iniciar-tour');
        if (!btn) return;

        e.preventDefault();

        var raw = btn.getAttribute('data-steps');
        if (!raw) {
            console.warn('[Tour] El botón .btn-iniciar-tour no tiene atributo data-steps.');
            return;
        }

        var pasos;
        try {
            pasos = JSON.parse(raw);
        } catch (err) {
            console.error('[Tour] data-steps no es un JSON válido:', err);
            return;
        }

        // ¿El tour corre dentro de un modal? (atributo data-tour-modal="#idModal")
        var enModal = !!btn.getAttribute('data-tour-modal');
        if (enModal) document.body.classList.add('tour-en-modal');

        var tour = new Shepherd.Tour({
            useModalOverlay: true,           // capa oscura con "hueco" en el elemento
            exitOnEsc: true,
            keyboardNavigation: true,
            defaultStepOptions: {
                scrollTo: { behavior: 'smooth', block: 'center' },
                cancelIcon: { enabled: true },
                modalOverlayOpeningPadding: 4,
                modalOverlayOpeningRadius: 6,
                // Evitar cierre accidental al hacer clic fuera cuando es un modal
                canClickTarget: false
            }
        });

        // Limpieza al terminar o cancelar el tour
        var limpiar = function () { document.body.classList.remove('tour-en-modal'); };
        tour.on('complete', limpiar);
        tour.on('cancel', limpiar);

        // Traducción: cada paso de data-steps -> paso de Shepherd
        pasos.forEach(function (p, i) {
            var esUltimo = i === pasos.length - 1;
            var botones = [];

            if (i > 0) {
                botones.push({
                    text: '← Atrás',
                    classes: 'shepherd-button-secondary',
                    action: function () { return this.back(); }
                });
            }
            botones.push({
                text: esUltimo ? 'Entendido 👍' : 'Siguiente →',
                action: function () { return esUltimo ? this.complete() : this.next(); }
            });

            var paso = {
                text: p.intro || '',
                buttons: botones
            };

            // Si el paso apunta a un elemento concreto, lo adjuntamos.
            // Si el elemento no existe en el DOM, se omite el attachTo y
            // el paso se muestra centrado (no rompe el tour).
            if (p.element && document.querySelector(p.element)) {
                paso.attachTo = { element: p.element, on: mapPosition(p.position) };
            }

            tour.addStep(paso);
        });

        if (tour.steps.length > 0) {
            tour.start();
        } else {
            limpiar();
        }
    });
}());
</script>

{{-- ===== Tablas: arrastrar con el mouse en horizontal y vertical ===== --}}
<script>
(function () {
    // El fixedHeader de DataTables ancla la cabecera al scroll de la página.
    // Aquí cada tabla tiene su propio scroll y la cabecera se fija con CSS sticky:
    // se desactiva para que no aparezca duplicada.
    function desactivarFixedHeader() {
        if (!window.jQuery || !jQuery.fn.dataTable) return;
        document.querySelectorAll('table').forEach(function (tabla) {
            if (!jQuery.fn.dataTable.isDataTable(tabla)) return;
            var dt = jQuery(tabla).DataTable();
            if (dt.fixedHeader) dt.fixedHeader.disable();
        });
    }

    function activarArrastre(cont) {
        if (cont.dataset.arrastreListo) return;   // no duplicar handlers
        cont.dataset.arrastreListo = '1';

        var arrastrando = false, seMovio = false;
        var xIni = 0, yIni = 0, sxIni = 0, syIni = 0;

        cont.addEventListener('mousedown', function (e) {
            if (e.button !== 0) return;               // solo botón izquierdo
            if (e.target.closest('a, button, input, select, textarea, label, .dropdown-menu')) return;

            var hayH = cont.scrollWidth  > cont.clientWidth;
            var hayV = cont.scrollHeight > cont.clientHeight;
            if (!hayH && !hayV) return;               // no hay nada que desplazar

            arrastrando = true;
            seMovio     = false;
            xIni  = e.pageX;         yIni  = e.pageY;
            sxIni = cont.scrollLeft; syIni = cont.scrollTop;
            cont.classList.add('arrastrando');
        });

        // En document y no en el contenedor: si el mouse se sale, el arrastre sigue
        document.addEventListener('mousemove', function (e) {
            if (!arrastrando) return;
            var dx = e.pageX - xIni, dy = e.pageY - yIni;
            if (Math.abs(dx) > 3 || Math.abs(dy) > 3) seMovio = true;
            cont.scrollLeft = sxIni - dx;
            cont.scrollTop  = syIni - dy;
            e.preventDefault();
        });

        document.addEventListener('mouseup', function () {
            if (!arrastrando) return;
            arrastrando = false;
            cont.classList.remove('arrastrando');
        });

        // Tras arrastrar, evitar que el gesto termine disparando un clic en la fila
        cont.addEventListener('click', function (e) {
            if (seMovio) {
                e.stopPropagation();
                e.preventDefault();
                seMovio = false;
            }
        }, true);
    }

    document.addEventListener('DOMContentLoaded', function () {
        desactivarFixedHeader();
        // Las tablas dentro de un modal usan el scroll del propio modal
        document.querySelectorAll('.table-responsive').forEach(function (cont) {
            if (cont.closest('.modal')) return;
            activarArrastre(cont);
        });
    });
}());
</script>

<style>
    /* Brillo visible al enfocar el recuadro de pegado, para que quede claro
       que ya se puede presionar Ctrl+V (un <div> enfocado no lo muestra por defecto). */
    #pegarVoucherZona:focus {
        border-color: #0d6efd;
        border-style: solid;
        box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25);
    }
</style>

<!-- Modal "Subir imagen de voucher": importar archivo o pegar (Ctrl+V) + vista previa + confirmar -->
<div class="modal fade" id="modalPegarVoucher" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-image"></i> Subir comprobante / documento</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="file" id="pegarVoucherArchivo" accept=".jpg,.jpeg,.png,.pdf,.doc,.docx" class="d-none">
                <button type="button" class="btn btn-outline-primary w-100 mb-3" id="pegarVoucherImportar">
                    <i class="bi bi-upload"></i> Importar imagen o documento
                </button>

                <div id="pegarVoucherZona" tabindex="0"
                     class="border border-2 border-dashed rounded d-flex align-items-center justify-content-center text-center text-muted p-4"
                     style="min-height:180px; cursor:text;">
                    <div id="pegarVoucherMensaje">
                        <i class="bi bi-clipboard-check fs-1 d-block mb-2"></i>
                        Haga clic aquí y presione <strong>Ctrl+V</strong> para pegar una captura.
                    </div>
                    <img id="pegarVoucherPreview" class="d-none img-fluid rounded" style="max-height:300px;">
                    <div id="pegarVoucherPreviewArchivo" class="d-none">
                        <i class="bi bi-file-earmark-check fs-1 d-block mb-2 text-success"></i>
                        <span id="pegarVoucherPreviewNombre" class="d-inline-block text-truncate" style="max-width:320px;" title=""></span>
                    </div>
                </div>
                <div id="pegarVoucherPistaReemplazo" class="small text-muted mt-1 d-none">
                    <i class="bi bi-arrow-repeat"></i> Haga clic en el recuadro y pegue (Ctrl+V) otra captura para reemplazarla.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-success" id="pegarVoucherConfirmar" disabled>
                    <i class="bi bi-check-lg"></i> Usar este archivo
                </button>
            </div>
        </div>
    </div>
</div>

<script>
// Botón "Pegar imagen" junto a cada campo de voucher/comprobante: abre un modal
// con una zona donde el usuario pega (Ctrl+V) la captura copiada (ej. con Recortes
// de Windows), ve la vista previa, y confirma con un botón antes de que se asigne
// al input real. Global, delegado a nivel documento: alcanza inputs agregados
// dinámicamente (filas de lote, pago masivo, etc.) sin tocar cada vista.
(function () {
    let _inputObjetivo = null;
    let _archivoElegido = null;

    // Campos de archivo que admiten imagen Y PDF (comprobantes/documentos donde
    // una captura de pantalla es una opción válida). Deliberadamente NO incluye
    // campos solo-imagen (avatar, fotos de camión) ni solo-PDF (RUAT, carnet,
    // licencia, documento de Contrato): ahí pegar una captura no tiene sentido.
    const _NOMBRES_VOUCHER = ['voucher', 'comprobante_pago', 'comprobante', 'archivo', 'documento_entrega'];
    const _SELECTOR_VOUCHER = _NOMBRES_VOUCHER.map(n => `input[type="file"][name="${n}"]`)
        .concat(_NOMBRES_VOUCHER.map(n => `input[type="file"][name$="[${n}]"]`))
        .concat([
            'input[type="file"][name="documentos[]"]',
            // Pagos masivos (proveedores/camión): algunos ya traen name="vouchers[id]"
            // al crearse, otros solo reciben su name real al enviar el formulario y
            // mientras tanto solo tienen id/clase — se cubren ambos casos.
            'input[type="file"][name^="vouchers["]',
            'input[type="file"][name^="split_vouchers["]',
            'input[type="file"].voucher_input',
            'input[type="file"][id^="voucher_input_"]',
            'input[type="file"][id^="voucher_f_"]',
            'input[type="file"][id^="split_voucher_"]',
        ])
        .join(', ');

    function _marcarInputsVoucherPegables(raiz) {
        const candidatos = raiz.matches?.(_SELECTOR_VOUCHER) ? [raiz] : [];
        candidatos.concat(Array.from(raiz.querySelectorAll?.(_SELECTOR_VOUCHER) || [])).forEach(function (input) {
            if (input.dataset.pegadoListo) return;
            input.dataset.pegadoListo = '1';
            input.classList.add('d-none'); // el modal reemplaza el "Choose File" nativo

            const boton = document.createElement('button');
            boton.type = 'button';
            boton.className = 'btn btn-outline-secondary btn-sm mt-1';
            boton.innerHTML = '<i class="bi bi-image"></i> Subir imagen';
            boton.addEventListener('click', function () { _abrirModalPegar(input); });
            input.insertAdjacentElement('afterend', boton);

            const confirmacion = document.createElement('div');
            confirmacion.className = 'small text-success mt-1 d-none';
            confirmacion.dataset.confirmacionPegado = '1';
            boton.insertAdjacentElement('afterend', confirmacion);

            input.addEventListener('change', function () {
                if (input.dataset.pegadoAhora) {
                    delete input.dataset.pegadoAhora;
                } else {
                    // Archivo elegido manualmente (no vía el botón "Subir imagen"):
                    // oculta la confirmación anterior para no dejar un aviso viejo.
                    confirmacion.classList.add('d-none');
                }
            });
        });
    }

    function _abrirModalPegar(input) {
        _inputObjetivo = input;
        _archivoElegido = null;
        document.getElementById('pegarVoucherArchivo').value = '';
        document.getElementById('pegarVoucherMensaje').classList.remove('d-none');
        document.getElementById('pegarVoucherPreview').classList.add('d-none');
        document.getElementById('pegarVoucherPreviewArchivo').classList.add('d-none');
        document.getElementById('pegarVoucherPistaReemplazo').classList.add('d-none');
        document.getElementById('pegarVoucherConfirmar').disabled = true;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalPegarVoucher')).show();
        setTimeout(() => document.getElementById('pegarVoucherZona').focus(), 200);
    }

    function _mostrarVistaPrevia(archivo) {
        if (!archivo) return;
        _archivoElegido = archivo;

        const preview = document.getElementById('pegarVoucherPreview');
        const previewArchivo = document.getElementById('pegarVoucherPreviewArchivo');

        if (archivo.type.startsWith('image/')) {
            preview.src = URL.createObjectURL(archivo);
            preview.classList.remove('d-none');
            previewArchivo.classList.add('d-none');
        } else {
            // PDF u otro documento: no se puede previsualizar como imagen,
            // se confirma con el nombre del archivo en su lugar.
            const nombreEl = document.getElementById('pegarVoucherPreviewNombre');
            nombreEl.textContent = archivo.name;
            nombreEl.title = archivo.name;
            previewArchivo.classList.remove('d-none');
            preview.classList.add('d-none');
        }

        document.getElementById('pegarVoucherMensaje').classList.add('d-none');
        document.getElementById('pegarVoucherPistaReemplazo').classList.remove('d-none');
        document.getElementById('pegarVoucherConfirmar').disabled = false;
    }

    document.getElementById('pegarVoucherImportar').addEventListener('click', function () {
        document.getElementById('pegarVoucherArchivo').click();
    });

    document.getElementById('pegarVoucherArchivo').addEventListener('change', function (e) {
        _mostrarVistaPrevia(e.target.files[0]);
    });

    document.getElementById('pegarVoucherZona').addEventListener('paste', function (e) {
        const items = (e.clipboardData || window.clipboardData)?.items;
        if (!items) return;
        const item = Array.from(items).find(it => it.type.startsWith('image/'));
        if (!item) return;

        const archivo = item.getAsFile();
        if (!archivo) return;

        e.preventDefault();
        _mostrarVistaPrevia(archivo);
    });

    document.getElementById('pegarVoucherConfirmar').addEventListener('click', function () {
        if (!_inputObjetivo || !_archivoElegido) return;

        const extension = _archivoElegido.type.split('/')[1] || 'png';
        const renombrado = new File([_archivoElegido], `voucher_${Date.now()}.${extension}`, { type: _archivoElegido.type });

        const dt = new DataTransfer();
        dt.items.add(renombrado);
        _inputObjetivo.files = dt.files;
        _inputObjetivo.dataset.pegadoAhora = '1';
        _inputObjetivo.dispatchEvent(new Event('change', { bubbles: true }));

        const confirmacion = _inputObjetivo.nextElementSibling.nextElementSibling;
        if (confirmacion?.dataset?.confirmacionPegado) {
            confirmacion.innerHTML = '<i class="bi bi-check-circle-fill"></i> Voucher cargado correctamente.';
            confirmacion.classList.remove('d-none');
        }

        bootstrap.Modal.getInstance(document.getElementById('modalPegarVoucher')).hide();
    });

    document.addEventListener('DOMContentLoaded', function () {
        _marcarInputsVoucherPegables(document);

        // Varias vistas inyectan filas/tablas con inputs de voucher vía
        // innerHTML (ej. Lotes de Pago, codigo_body) en vez de abrir un modal
        // Bootstrap, así que 'shown.bs.modal' no las alcanza. Un observer
        // global cubre cualquier inserción dinámica sin tocar cada vista.
        new MutationObserver(function (mutaciones) {
            mutaciones.forEach(function (m) {
                m.addedNodes.forEach(function (nodo) {
                    if (nodo.nodeType !== 1) return;
                    _marcarInputsVoucherPegables(nodo);
                });
            });
        }).observe(document.body, { childList: true, subtree: true });
    });
}());
</script>