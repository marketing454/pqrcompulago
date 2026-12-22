<?php
require_once 'includes/bootstrap.php';
$show_search = ($_GET['modo'] ?? '') === 'consultar';
$search_reference = $show_search && is_string($_GET['radicado'] ?? null) ? $_GET['radicado'] : '';
if (!is_string($search_reference) || !preg_match('/\A[A-Za-z0-9][A-Za-z0-9-]{7,29}\z/', $search_reference)) {
    $search_reference = '';
}
$request_types = [
    'Petición' => ['Petición', 'fa-paper-plane'],
    'Cotización' => ['Cotización', 'fa-file-invoice-dollar'],
    'Consultas' => ['Consulta', 'fa-circle-question'],
    'Quejas' => ['Queja', 'fa-triangle-exclamation'],
    'Reclamos' => ['Reclamo', 'fa-file-circle-exclamation'],
    'Garantía' => ['Garantía', 'fa-screwdriver-wrench'],
    'Derecho de Retracto' => ['Derecho de retracto', 'fa-arrow-rotate-left'],
    'Reversión del Pago' => ['Reversión del pago', 'fa-credit-card'],
    'Otros' => ['Otro', 'fa-ellipsis'],
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Atención Al Cliente - PQRS | Compulago</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="public/css/style.css">
    <link rel="stylesheet" href="public/css/loading.css">
    <link rel="stylesheet" href="public/css/portal.css?v=<?= filemtime(__DIR__ . '/public/css/portal.css') ?>">
    <link rel="stylesheet" href="public/css/pixel-select.css">
    <script src="public/js/pixel-select.js" defer></script>
</head>
<body class="pqr-portal">
    <header class="portal-header">
        <div class="portal-header-inner">
            <a class="portal-brand" href="index.php" aria-label="Compulago, atención al cliente">
                <img src="public/images/compulago-logo.svg" width="275" height="85" alt="Compulago">
                <span>Atención al cliente</span>
            </a>
            <nav class="portal-nav" aria-label="Atención al cliente">
                <a href="index.php" id="tabCreate"<?= $show_search ? '' : ' aria-current="page"' ?>>Radicar PQR</a>
                <a href="index.php?modo=consultar" id="tabSearch"<?= $show_search ? ' aria-current="page"' : '' ?>>Consultar PQR</a>
            </nav>
        </div>
    </header>

    <main class="portal-shell">
        <div id="viewCreate"<?= $show_search ? ' hidden' : '' ?>>
            <div class="portal-contact-banner">
                <h1 tabindex="-1">Contáctanos</h1>
                <p>Queremos escucharte. Si necesitas reportar una novedad, presentar una inquietud o recibir apoyo de nuestro equipo, puedes comunicarte con nuestra línea de atención o registrar tu caso en el formulario disponible.</p>
            </div>
            <div class="portal-form-panel">
                <form id="pqrForm" action="process_pqr.php" method="POST" enctype="multipart/form-data">
                <?php echo csrf_input(); ?>
                <div style="position: absolute; left: -10000px; width: 1px; height: 1px; overflow: hidden;" aria-hidden="true">
                    <label for="website">Website</label>
                    <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
                </div>

                <nav class="portal-stepper" aria-label="Progreso de la solicitud" hidden>
                    <ol>
                        <li><button type="button" aria-controls="datos-personales"><span aria-hidden="true">01</span> Datos</button></li>
                        <li><button type="button" aria-controls="datos-solicitud"><span aria-hidden="true">02</span> Solicitud</button></li>
                        <li><button type="button" aria-controls="confirmar-envio"><span aria-hidden="true">03</span> Envío</button></li>
                    </ol>
                </nav>
                
                <section class="portal-form-section" id="datos-personales" aria-labelledby="personal-title">
                    <div class="portal-section-heading">
                        <h2 id="personal-title" tabindex="-1">Datos personales</h2>
                        <p>Completa los datos de identificación y contacto.</p>
                        <p class="portal-section-note">Los campos con <span class="required">*</span> son obligatorios.</p>
                    </div>

                    <div class="portal-section-fields">
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="nombre">Nombre <span class="required">*</span></label>
                            <input type="text" id="nombre" name="nombre" data-validate="name" required maxlength="100" autocomplete="given-name" placeholder="Tu nombre">
                        </div>
                        <div class="form-group">
                            <label for="apellido">Apellido <span class="required">*</span></label>
                            <input type="text" id="apellido" name="apellido" data-validate="name" required maxlength="100" autocomplete="family-name" placeholder="Tu apellido">
                        </div>
                        <div class="form-group">
                            <label for="tipo_doc">Tipo de documento <span class="required">*</span></label>
                            <select id="tipo_doc" name="tipo_doc" data-validate required>
                                <option value="" disabled selected>Selecciona una opción</option>
                                <option value="Cédula de Ciudadanía">Cédula de Ciudadanía</option>
                                <option value="Cédula de Extranjería">Cédula de Extranjería</option>
                                <option value="NIT">NIT</option>
                                <option value="Pasaporte">Pasaporte</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="documento">Número de documento <span class="required">*</span></label>
                            <input type="text" id="documento" name="documento" data-validate="document" required maxlength="100" placeholder="Ej: 123456789">
                        </div>
                        <div class="form-group">
                            <label for="telefono">Teléfono o celular <span class="required">*</span></label>
                            <div class="portal-phone-control">
                                <span class="portal-phone-flag" aria-hidden="true"></span>
                                <input type="hidden" name="phone_prefix" value="+57">
                                <input type="tel" id="telefono" name="telefono" data-validate="phone" required autocomplete="tel-national" aria-label="Teléfono o celular de Colombia, indicativo más 57" placeholder="321 123 4567">
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="email">Correo electrónico <span class="required">*</span></label>
                            <div class="portal-email-control">
                                <input type="email" id="email" name="email" data-validate="email" required maxlength="254" placeholder="ejemplo@correo.com" autocomplete="off" aria-describedby="emailHint">
                                <i class="fa-regular fa-envelope" aria-hidden="true"></i>
                                <div id="emailSuggestions" class="suggestions-container"></div>
                            </div>
                            <p id="emailHint" class="portal-field-hint">Aquí recibirás respuesta a tu PQR.</p>
                        </div>
                        <div class="form-group">
                            <label for="departamento">Departamento</label>
                            <select id="departamento" name="departamento" data-validate>
                                <option value="" disabled selected>Cargando departamentos...</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="ciudad">Ciudad</label>
                            <select id="ciudad" name="ciudad" data-validate disabled>
                                <option value="" disabled selected>Elige el departamento</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="direccion">Dirección</label>
                            <input type="text" id="direccion" name="direccion" data-validate maxlength="500" autocomplete="street-address" placeholder="Dirección de correspondencia">
                        </div>
                    </div>
                    </div>
                </section>

                <section class="portal-form-section" id="datos-solicitud" aria-labelledby="request-title">
                    <div class="portal-section-heading">
                        <h2 id="request-title" tabindex="-1">Tu solicitud</h2>
                        <p>Selecciona el tipo de PQR y cuéntanos qué sucedió.</p>
                        <p class="portal-section-note">Si tienes un número de pedido, inclúyelo en el detalle. Los adjuntos son opcionales.</p>
                    </div>

                    <div class="portal-section-fields">
                    <fieldset class="portal-request-types">
                        <legend>Tipo de solicitud <span class="required">*</span></legend>
                        <div class="portal-type-grid">
                            <?php foreach ($request_types as $value => [$label, $icon]): ?>
                                <label class="portal-type-option">
                                    <input type="radio" name="tipo_pqr" value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>"<?= $value === 'Petición' ? ' checked' : '' ?> required>
                                    <span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
                                    <i class="fa-solid <?= htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') ?> portal-type-icon" aria-hidden="true"></i>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>

                    <div class="form-group full-width">
                        <label for="comentario">Detalle de la solicitud <span class="required">*</span></label>
                        <textarea id="comentario" name="comentario" data-validate required maxlength="10000" placeholder="Describe tu solicitud y dinos cómo podemos ayudarte."></textarea>
                    </div>

                    <div class="pqr-upload">
                        <button type="button" id="attachmentReopen" class="pqr-upload-browse" aria-controls="attachmentCard" hidden>Agregar archivos</button>
                        <section id="attachmentCard" class="pqr-upload-card" aria-labelledby="attachmentTitle">
                            <div class="pqr-upload-controls">
                                <header class="pqr-upload-header">
                                    <div class="pqr-upload-badge">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <defs><path id="uploadCloud" d="M4.9 16.1A7 7 0 1 1 15.7 9h1.8a4.5 4.5 0 0 1 2.4 8.3M12 13v8m-4-4 4-4 4 4"/></defs>
                                            <use href="#uploadCloud"/>
                                        </svg>
                                    </div>
                                    <div class="pqr-upload-heading">
                                        <h3 id="attachmentTitle">Subir archivos</h3>
                                        <p>Agrega archivos de soporte a tu solicitud.</p>
                                    </div>
                                    <button type="button" id="attachmentClose" class="pqr-upload-icon-button" aria-label="Cerrar adjuntos" hidden>
                                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                                    </button>
                                </header>
                                <label id="dropzoneSoporte" class="pqr-upload-dropzone" for="soporteInput">
                                    <svg class="pqr-upload-cloud" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <use href="#uploadCloud"/>
                                    </svg>
                                    <strong>Elige un archivo o arrástralo aquí.</strong>
                                    <span id="attachmentHint">JPG, PNG o PDF. Hasta 4 archivos de 2 MB cada uno.</span>
                                    <span class="pqr-upload-picker">
                                        <span class="pqr-upload-browse" aria-hidden="true">Buscar archivos</span>
                                        <input type="file" name="soporte[]" id="soporteInput" class="pqr-upload-input" multiple accept=".jpg,.jpeg,.png,.pdf" aria-label="Buscar archivos adjuntos" aria-describedby="attachmentHint attachmentStatus">
                                    </span>
                                </label>
                                <p id="attachmentStatus" class="pqr-upload-status" role="status"></p>
                            </div>
                            <ul id="soporteFileList" class="pqr-upload-list" aria-label="Archivos adjuntos"></ul>
                        </section>
                    </div>
                    </div>
                </section>

                <section class="portal-form-section portal-consent" id="confirmar-envio" aria-labelledby="consent-title">
                    <div class="portal-section-heading">
                        <h2 id="consent-title" tabindex="-1">Autorización y envío</h2>
                        <p>Revisa tus datos y marca la autorización para habilitar el envío.</p>
                        <p class="portal-section-note">Guarda el número de radicado para consultar el estado de tu solicitud.</p>
                    </div>

                    <div class="portal-section-fields">
                    <dl class="portal-review" hidden>
                        <div><dt>Tipo de solicitud</dt><dd id="reviewRequestType"></dd></div>
                        <div><dt>Correo de contacto</dt><dd id="reviewEmail"></dd></div>
                    </dl>
                    
                    <!-- Checkbox de Autorización -->
                    <div class="legal-checkbox-wrapper">
                        <input type="checkbox" id="check_datos" name="check_datos" value="on" data-validate required>
                        <label for="check_datos" class="legal-text-label">
                            Autorizo a COMPULAGO S.A.S. para tratar mis datos personales con la finalidad de registrar, gestionar, responder y hacer seguimiento a esta solicitud, así como para enviarme al correo electrónico indicado las comunicaciones relacionadas con este trámite, conforme a la Política de Tratamiento de Datos Personales.
                        </label>
                    </div>

                    <div class="bouncy-accordion bouncy-accordion-light">
                        <details name="politicas-pqr">
                            <summary>
                                <i class="fa-solid fa-shield-halved bouncy-accordion-icon" aria-hidden="true"></i>
                                <span>Aviso de privacidad</span>
                                <i class="fa-solid fa-chevron-down bouncy-accordion-chevron" aria-hidden="true"></i>
                            </summary>
                            <div class="bouncy-accordion-content">
                                COMPULAGO S.A.S., identificada con NIT 804.004.992-1, en calidad de Responsable del Tratamiento de Datos Personales, le informa que la información suministrada a través de este formulario será tratada de manera segura y confidencial con el único propósito de gestionar, dar trámite y responder a su requerimiento de atención al cliente. Puede ejercer sus derechos de conocer, actualizar, rectificar y suprimir sus datos escribiendo a <a href="mailto:soporte@compulago.com">soporte@compulago.com</a>.
                            </div>
                        </details>
                        <details name="politicas-pqr">
                            <summary>
                                <i class="fa-regular fa-file-lines bouncy-accordion-icon" aria-hidden="true"></i>
                                <span>Tratamiento de datos personales</span>
                                <i class="fa-solid fa-chevron-down bouncy-accordion-chevron" aria-hidden="true"></i>
                            </summary>
                            <div class="bouncy-accordion-content">
                                Los datos personales recolectados a través de esta plataforma de PQRS serán almacenados en nuestros servidores conforme a lo establecido en la Ley Estatutaria 1581 de 2012 y el Decreto 1377 de 2013 de Colombia. Para conocer en detalle nuestra política institucional, finalidades de tratamiento y canales de atención, consulte nuestra <a href="https://compulago.com/politica-de-tratamiento-de-datos-personales/" target="_blank" rel="noopener noreferrer">Política Integral de Tratamiento de Datos Personales</a>.
                            </div>
                        </details>
                    </div>

                    </div>
                </section>

                <div class="portal-form-actions">
                    <button type="button" class="portal-back" hidden><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Atrás</button>
                    <button type="submit" class="portal-submit portal-next" hidden>Continuar <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>
                    <button type="submit" class="portal-submit" id="btnSubmit">
                        <span>Enviar solicitud</span>
                        <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                    </button>
                </div>
                </form>
            </div>
        </div>

        <div id="viewSearch"<?= $show_search ? '' : ' hidden' ?>>
        <div class="search-card-container">
            <div class="search-hero-header">
                <h1 tabindex="-1">Consulta y seguimiento de requerimientos</h1>
                <p>Verifica el estado actual de tu solicitud ingresando tu <strong>Número de Radicado</strong> y el <strong>correo o documento</strong> registrado.</p>
            </div>

            <form id="formSearchPqr" method="POST">
                <div class="search-input-box">
                    <div class="form-group">
                        <label for="pqrQueryInput">Número de radicado</label>
                        <input type="text" id="pqrQueryInput" data-validate="reference" placeholder="PQR-2026-XXXXXXXX" value="<?= htmlspecialchars($search_reference, ENT_QUOTES, 'UTF-8') ?>" required autocomplete="off" maxlength="30">
                    </div>
                    <div class="form-group">
                        <label for="pqrVerificationInput">Correo o documento registrado</label>
                        <input type="text" id="pqrVerificationInput" data-validate="verification" placeholder="Correo o número de documento" required autocomplete="off" maxlength="254">
                    </div>
                    <button type="submit" class="btn-lookup" id="btnLookup">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <span>Consultar Estado</span>
                    </button>
                </div>
            </form>

            <!-- Estado de Carga -->
            <div id="searchLoading" style="display: none; text-align: center; padding: 2.5rem 1rem;">
                <i class="fa-solid fa-circle-notch fa-spin" style="font-size: 2.2rem; color: var(--compu-green-dark); margin-bottom: 12px;"></i>
                <p style="color: var(--text-secondary); font-weight: 600;">Consultando en el sistema oficial de Compulago...</p>
            </div>

            <!-- Mensaje de Error / No Encontrado -->
            <div id="searchNotFound" style="display: none; background: #fff5f5; border: 1.5px solid #fecaca; border-radius: var(--radius-sm); padding: 1.4rem; text-align: center; color: #b91c1c; margin-top: 1.5rem;">
                <i class="fa-solid fa-triangle-exclamation" style="font-size: 1.6rem; margin-bottom: 8px; display: block;"></i>
                <div id="searchNotFoundMsg" style="font-weight: 700; font-size: 0.95rem;">No se encontraron resultados para los datos ingresados.</div>
                <div style="font-size: 0.84rem; color: #7f1d1d; margin-top: 4px;">Por favor verifica que el radicado o número de documento esté bien escrito.</div>
            </div>

            <!-- Contenedor de Resultados -->
            <div id="searchResultsContainer"></div>
        </div>
    </div>

</main>

<footer class="portal-footer">
    <p>Compulago S.A.S. &copy; <?php echo date('Y'); ?> • Todos los derechos reservados</p>
</footer>

<script src="public/js/loading.js"></script>
<script src="public/js/app.js"></script>
</body>
</html>
