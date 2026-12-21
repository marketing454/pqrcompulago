document.addEventListener('DOMContentLoaded', () => {
    const modeLinks = [document.getElementById('tabCreate'), document.getElementById('tabSearch')];
    modeLinks.forEach((link, index) => {
        link?.addEventListener('click', event => {
            if (event.defaultPrevented || event.button !== 0 || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;

            event.preventDefault();
            switchMode(index === 0 ? 'create' : 'search');
            history.replaceState(null, '', link.href);
        });
    });

    // 2. Manejo Avanzado de Dropzone con Lista Interactiva y Borrado
    initFileManager('dropzoneSoporte', 'soporteInput', 'soporteFileList', 4, 2);

    // 3. Departamentos y Municipios de Colombia
    initColombiaData();

    // 4. Autocompletado de Correos Electrónicos
    initEmailSuggestions();

    const searchForm = document.getElementById('formSearchPqr');
    if (searchForm) {
        const { validateSections } = initFieldValidation(searchForm);
        searchForm.noValidate = true;
        searchForm.addEventListener('submit', event => {
            event.preventDefault();
            const invalid = validateSections([searchForm]);
            if (invalid) invalid.focus();
            else handlePqrSearch();
        });
    }

    // 5. Validación y Feedback Visual de Envío
    const pqrForm = document.getElementById('pqrForm');
    const btnSubmit = document.getElementById('btnSubmit');

    if (pqrForm && btnSubmit) {
        const updateSubmitButton = initRequestWizard(pqrForm, btnSubmit);
        pqrForm.addEventListener('submit', (e) => {
            if (e.defaultPrevented) return;

            pqrForm.dataset.loadingHandled = 'true';

            const soporteInput = document.getElementById('soporteInput');
            const hasFiles = soporteInput && soporteInput.files.length > 0;
            if (window.PqrLoading) {
                window.PqrLoading.setButtonLoading(btnSubmit, hasFiles ? 'Subiendo...' : 'Enviando...');
                window.PqrLoading.show(hasFiles ? 'Subiendo tus archivos...' : 'Enviando tu solicitud...');
            } else {
                btnSubmit.disabled = true;
                btnSubmit.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i><span>Procesando Solicitud...</span>';
                btnSubmit.style.opacity = '0.85';
                btnSubmit.style.cursor = 'wait';
            }
        });
        window.addEventListener('pageshow', () => {
            window.PqrLoading?.restoreButton(btnSubmit);
            updateSubmitButton();
        });
    }
});

function initFieldValidation(form) {
    const missingMessages = {
        nombre: 'Escribe tu nombre.',
        apellido: 'Escribe tu apellido.',
        tipo_doc: 'Elige un tipo de documento.',
        documento: 'Escribe tu número de documento.',
        telefono: 'Escribe tu número de teléfono.',
        email: 'Escribe tu correo electrónico.',
        comentario: 'Describe tu solicitud.',
        check_datos: 'Autoriza el tratamiento de datos para enviar tu solicitud.',
        pqrQueryInput: 'Escribe el número de radicado.',
        pqrVerificationInput: 'Escribe el correo o documento registrado.'
    };

    const fields = [...form.querySelectorAll('[data-validate]')];
    const messages = new Map();
    const touched = new WeakSet();

    function isEmail(value) {
        const [local, domain, ...rest] = value.split('@');
        return !rest.length && Boolean(domain) && local.length <= 64 && value.length <= 254
            && /^[A-Za-z0-9!#$%&'*+/=?^_\x60{|}~-]+(?:\.[A-Za-z0-9!#$%&'*+/=?^_\x60{|}~-]+)*$/.test(local)
            && /^(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?\.)+[A-Za-z](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?$/.test(domain);
    }

    function getError(field, value) {
        if (!field.willValidate) return '';
        if (field.validity.valueMissing || (field.required && !value)) return missingMessages[field.id];
        if (!value) return '';
        if (field.maxLength > 0 && value.length > field.maxLength) return `Usa máximo ${field.maxLength} caracteres.`;

        switch (field.dataset.validate) {
            case 'name':
                return /^[\p{L}\p{M}][\p{L}\p{M} .'-]{0,99}$/u.test(value) ? '' : 'Usa letras, espacios, puntos, guiones o apóstrofes.';
            case 'document':
                return /^[A-Za-z0-9][A-Za-z0-9 .#-]{0,99}$/.test(value) ? '' : 'Ingresa un documento que empiece con una letra o número. Puedes incluir espacios, puntos, # o guiones.';
            case 'phone':
                return /^[0-9 ()-]+$/.test(value) && /^\d{7,15}$/.test(value.replace(/\D/g, '')) ? '' : 'Ingresa un teléfono de 7 a 15 dígitos.';
            case 'email':
                return isEmail(value) && !field.validity.typeMismatch ? '' : 'Ingresa un correo válido, como nombre@correo.com.';
            case 'reference':
                return /^[A-Za-z0-9][A-Za-z0-9-]{7,29}$/.test(value) ? '' : 'El radicado debe tener entre 8 y 30 caracteres. Usa letras, números o guiones.';
            case 'verification':
                return isEmail(value) || (value.replace(/[^A-Za-z0-9]/g, '').length >= 6 && !value.includes('@')) ? '' : 'Ingresa un correo válido o un documento de al menos 6 caracteres.';
            default:
                return '';
        }
    }

    function validate(field) {
        const value = field.value.trim();
        const error = getError(field, value);
        const valid = field.willValidate && Boolean(value) && !error && field.type !== 'checkbox';
        const { message, icon, text } = messages.get(field);
        const statusText = error || (valid ? 'Formato válido.' : '');
        if (text.textContent !== statusText) text.textContent = statusText;
        if (error || valid) {
            message.dataset.state = error ? 'invalid' : 'valid';
            icon.className = `fa-regular ${error ? 'fa-circle-xmark' : 'fa-circle-check'}`;
        } else {
            delete message.dataset.state;
        }
        if (error) field.setAttribute('aria-invalid', 'true');
        else field.removeAttribute('aria-invalid');
        field.toggleAttribute('data-valid-field', valid);
        return Boolean(error);
    }

    fields.forEach(field => {
        const message = document.createElement('p');
        const icon = document.createElement('i');
        const text = document.createElement('span');
        icon.setAttribute('aria-hidden', 'true');
        message.className = 'portal-field-message';
        message.id = `${field.id}-validation`;
        message.setAttribute('aria-live', 'polite');
        message.append(icon, text);
        const description = field.getAttribute('aria-describedby');
        field.setAttribute('aria-describedby', description ? `${description} ${message.id}` : message.id);
        field.closest('.form-group, .legal-checkbox-wrapper').append(message);
        messages.set(field, { message, icon, text });

        field.addEventListener('blur', () => {
            touched.add(field);
            validate(field);
        });
        field.addEventListener('input', () => {
            if (touched.has(field)) validate(field);
        });
        field.addEventListener('change', () => {
            touched.add(field);
            validate(field);
        });
    });

    function validateSections(sections) {
        let firstInvalid;
        for (const field of fields) {
            if (!sections.some(section => section.contains(field))) continue;
            touched.add(field);
            if (validate(field) && !firstInvalid) firstInvalid = field;
        }
        return firstInvalid;
    }

    return {
        validateSections,
        allFieldsAreValid: () => fields.every(field => !getError(field, field.value.trim()))
    };
}

function initRequestWizard(form, submitButton) {
    const stepper = form.querySelector('.portal-stepper');
    const steps = [...form.querySelectorAll('.portal-form-section')];
    const stepButtons = [...stepper.querySelectorAll('button')];
    const backButton = form.querySelector('.portal-back');
    const nextButton = form.querySelector('.portal-next');
    const review = form.querySelector('.portal-review');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const { validateSections, allFieldsAreValid } = initFieldValidation(form);
    let current = 0;

    function canSubmit() {
        return form.elements.check_datos.checked
            && Boolean(form.querySelector('[name="tipo_pqr"]:checked'))
            && allFieldsAreValid();
    }

    function updateSubmitButton() {
        if (submitButton.dataset.pqrLoading === 'true') return;
        submitButton.disabled = !canSubmit();
    }

    function showStep(target, moveFocus = true) {
        const direction = target > current ? 1 : -1;
        const last = target === steps.length - 1;
        current = target;

        steps.forEach((step, index) => { step.hidden = index !== current; });
        stepButtons.forEach((button, index) => {
            if (index === current) button.setAttribute('aria-current', 'step');
            else button.removeAttribute('aria-current');
            button.classList.toggle('is-complete', index < current);
        });
        backButton.hidden = current === 0;
        nextButton.hidden = last;
        submitButton.hidden = !last;
        updateSubmitButton();

        if (last) {
            const type = form.querySelector('[name="tipo_pqr"]:checked');
            review.querySelector('#reviewRequestType').textContent = type?.labels[0]?.textContent.trim() ?? '';
            review.querySelector('#reviewEmail').textContent = form.elements.email.value;
        }

        if (!moveFocus) return;
        form.scrollIntoView({ block: 'start' });
        const step = steps[current];
        step.querySelector('h2').focus({ preventScroll: true });
        if (!reducedMotion.matches) {
            step.animate([{ opacity: 0, transform: `translateX(${direction * 8}px)` }, { opacity: 1, transform: 'none' }], {
                duration: 170,
                easing: 'cubic-bezier(0.22, 1, 0.36, 1)'
            });
        }
    }

    function requestStep(target) {
        if (target <= current) {
            if (target !== current) showStep(target);
            return;
        }

        const invalid = validateSections(steps.slice(0, target));
        if (invalid) {
            const invalidStep = steps.indexOf(invalid.closest('.portal-form-section'));
            if (invalidStep !== current) showStep(invalidStep);
            invalid.focus();
            return;
        }
        showStep(target);
    }

    stepper.hidden = false;
    review.hidden = false;
    form.noValidate = true;
    form.dataset.wizard = 'true';
    showStep(0, false);

    stepButtons.forEach((button, index) => button.addEventListener('click', () => requestStep(index)));
    backButton.addEventListener('click', () => showStep(current - 1));
    form.addEventListener('input', updateSubmitButton);
    form.addEventListener('change', updateSubmitButton);
    form.addEventListener('submit', event => {
        if (current < steps.length - 1) {
            event.preventDefault();
            requestStep(current + 1);
            return;
        }

        if (canSubmit()) return;

        event.preventDefault();
        updateSubmitButton();
        const invalid = validateSections(steps) || form.querySelector('[name="tipo_pqr"]');
        const invalidStep = steps.indexOf(invalid.closest('.portal-form-section'));
        if (invalidStep >= 0 && invalidStep !== current) showStep(invalidStep);
        invalid.focus();
    });

    return updateSubmitButton;
}

/**
 * 2. Gestor de Archivos Interactivo estilo 21st.dev
 */
function initFileManager(containerId, inputId, listId, maxFiles = 4, maxMbPerFile = 2) {
    const container = document.getElementById(containerId);
    const input = document.getElementById(inputId);
    const list = document.getElementById(listId);
    const status = document.getElementById('attachmentStatus');
    const uploadCard = document.getElementById('attachmentCard');
    const closeButton = document.getElementById('attachmentClose');
    const reopenButton = document.getElementById('attachmentReopen');

    if (!container || !input || !list || !status || !uploadCard || !closeButton || !reopenButton) return;

    let currentFiles = [];

    closeButton.hidden = false;
    closeButton.addEventListener('click', () => {
        uploadCard.hidden = true;
        const count = currentFiles.length;
        reopenButton.textContent = count ? `Ver archivos adjuntos (${count})` : 'Agregar archivos';
        reopenButton.hidden = false;
        reopenButton.focus();
    });
    reopenButton.addEventListener('click', () => {
        uploadCard.hidden = false;
        reopenButton.hidden = true;
        input.focus();
    });

    container.addEventListener('dragover', (e) => {
        e.preventDefault();
        container.classList.add('dragover');
    });

    container.addEventListener('dragleave', () => {
        container.classList.remove('dragover');
    });

    container.addEventListener('drop', (e) => {
        e.preventDefault();
        container.classList.remove('dragover');
        if (e.dataTransfer.files.length > 0) {
            addFiles(Array.from(e.dataTransfer.files));
        }
    });

    input.addEventListener('change', () => {
        if (input.files.length > 0) {
            addFiles(Array.from(input.files));
        }
    });

    function addFiles(newFiles) {
        const allowedExtensions = ['jpg', 'jpeg', 'png', 'pdf'];
        const maxSizeBytes = maxMbPerFile * 1024 * 1024;
        const errors = new Set();

        newFiles.forEach(file => {
            if (currentFiles.length >= maxFiles) {
                errors.add(`Puedes adjuntar hasta ${maxFiles} archivos.`);
                return;
            }

            const ext = file.name.split('.').pop().toLowerCase();
            if (!allowedExtensions.includes(ext)) {
                errors.add(`«${file.name}» debe ser JPG, PNG o PDF.`);
                return;
            }

            if (file.size > maxSizeBytes) {
                errors.add(`«${file.name}» supera el límite de ${maxMbPerFile} MB.`);
                return;
            }

            // Evitar duplicados por nombre y tamaño
            const isDuplicate = currentFiles.some(f => f.name === file.name && f.size === file.size);
            if (!isDuplicate) {
                currentFiles.push(file);
            }
        });

        syncInputFiles();
        renderFileList();
        updateStatus([...errors].join(' '));
    }

    function removeFile(index) {
        currentFiles.splice(index, 1);
        syncInputFiles();
        renderFileList();
        updateStatus();
        const removeButtons = list.querySelectorAll('.pqr-upload-remove');
        (removeButtons[Math.min(index, removeButtons.length - 1)] || input).focus();
    }

    function updateStatus(error = '') {
        status.toggleAttribute('data-error', Boolean(error));
        const count = currentFiles.length;
        const countText = count === 1 ? '1 archivo adjunto.' : `${count} archivos adjuntos.`;
        status.textContent = error ? `${error} ${countText}` : countText;
    }

    function syncInputFiles() {
        const dt = new DataTransfer();
        currentFiles.forEach(file => dt.items.add(file));
        input.files = dt.files;
    }

    function renderFileList() {
        list.innerHTML = '';
        currentFiles.forEach((file, index) => {
            const ext = file.name.split('.').pop().toLowerCase();
            const format = ext === 'jpeg' ? 'JPG' : ext.toUpperCase();
            const size = file.size >= 1024 * 1024
                ? `${(file.size / 1024 / 1024).toFixed(2)} MB`
                : file.size >= 1024 ? `${Math.round(file.size / 1024)} KB` : `${file.size} B`;

            const card = document.createElement('li');
            card.className = 'pqr-upload-file';
            card.innerHTML = `
                <span class="pqr-upload-format" aria-hidden="true">${format}</span>
                <div class="pqr-upload-file-details">
                    <strong>${escapeHtml(file.name)}</strong>
                    <span>${size} <span aria-hidden="true">·</span> <span class="pqr-upload-ready">Listo para enviar</span></span>
                </div>
                <i class="fa-regular fa-circle-check pqr-upload-ready" aria-hidden="true"></i>
                <button type="button" class="pqr-upload-icon-button pqr-upload-remove" title="Eliminar archivo">
                    <i class="fa-regular fa-trash-can" aria-hidden="true"></i>
                </button>
            `;

            const removeButton = card.querySelector('.pqr-upload-remove');
            removeButton.setAttribute('aria-label', `Eliminar ${file.name}`);
            removeButton.addEventListener('click', () => {
                removeFile(index);
            });

            list.appendChild(card);
        });
    }

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
}

/**
 * 3. Departamentos y Municipios de Colombia
 */
const colombiaData = {
    "Antioquia": ["Medellín", "Bello", "Itagüí", "Envigado", "Apartadó", "Rionegro", "Turbo", "Caucasia"],
    "Atlántico": ["Barranquilla", "Soledad", "Malambo", "Sabanalarga", "Puerto Colombia", "Baranoa"],
    "Bogotá D.C.": ["Bogotá D.C."],
    "Bolívar": ["Cartagena", "Magangué", "Turbaco", "El Carmen de Bolívar", "Arjona"],
    "Boyacá": ["Tunja", "Duitama", "Sogamoso", "Chiquinquirá", "Puerto Boyacá"],
    "Caldas": ["Manizales", "La Dorada", "Riosucio", "Villamaría", "Chinchiná"],
    "Caquetá": ["Florencia", "San Vicente del Caguán"],
    "Casanare": ["Yopal", "Aguazul", "Villanueva"],
    "Cauca": ["Popayán", "Santander de Quilichao", "Puerto Tejada"],
    "Cesar": ["Valledupar", "Aguachica", "Agustín Codazzi", "Bosconia"],
    "Chocó": ["Quibdó", "Istmina"],
    "Córdoba": ["Montería", "Cereté", "Sahagún", "Lorica", "Montelíbano"],
    "Cundinamarca": ["Soacha", "Girardot", "Zipaquirá", "Facatativá", "Chía", "Mosquera", "Madrid", "Funza"],
    "Huila": ["Neiva", "Pitalito", "Garzón", "La Plata"],
    "La Guajira": ["Riohacha", "Maicao", "Uribia", "San Juan del Cesar"],
    "Magdalena": ["Santa Marta", "Ciénaga", "Fundación", "Plato", "El Banco"],
    "Meta": ["Villavicencio", "Acacías", "Granada"],
    "Nariño": ["Pasto", "Ipiales", "Tumaco", "Tuquerres"],
    "Norte de Santander": ["Cúcuta", "Ocaña", "Villa del Rosario", "Los Patios", "Pamplona"],
    "Quindío": ["Armenia", "Calarcá", "Montenegro", "Quimbaya"],
    "Risaralda": ["Pereira", "Dosquebradas", "Santa Rosa de Cabal"],
    "Santander": ["Bucaramanga", "Floridablanca", "Barrancabermeja", "Girón", "Piedecuesta", "San Gil"],
    "Sucre": ["Sincelejo", "Corozal", "San Marcos"],
    "Tolima": ["Ibagué", "Espinal", "Melgar", "Chaparral"],
    "Valle del Cauca": ["Cali", "Buenaventura", "Palmira", "Tuluá", "Yumbo", "Cartago", "Buga", "Jamundí"],
    "Arauca": ["Arauca", "Tame", "Saravena"],
    "Guaviare": ["San José del Guaviare"],
    "Putumayo": ["Mocoa", "Puerto Asís", "Orito"],
    "San Andrés y Providencia": ["San Andrés", "Providencia"],
    "Amazonas": ["Leticia"],
    "Guainía": ["Inírida"],
    "Vaupés": ["Mitú"],
    "Vichada": ["Puerto Carreño"]
};

function initColombiaData() {
    const depSelect = document.getElementById('departamento');
    const citySelect = document.getElementById('ciudad');

    if (!depSelect || !citySelect) return;

    depSelect.innerHTML = '<option value="" disabled selected>Elige un departamento</option>';
    Object.keys(colombiaData).sort().forEach(dep => {
        const option = document.createElement('option');
        option.value = dep;
        option.textContent = dep;
        depSelect.appendChild(option);
    });

    depSelect.addEventListener('change', () => {
        const selectedDep = depSelect.value;
        const cities = colombiaData[selectedDep] || [];

        citySelect.innerHTML = '<option value="" disabled selected>Selecciona una ciudad</option>';
        cities.sort().forEach(city => {
            const option = document.createElement('option');
            option.value = city;
            option.textContent = city;
            citySelect.appendChild(option);
        });

        citySelect.disabled = false;
        citySelect.dispatchEvent(new Event('change'));
    });
}

/**
 * 4. Autocompletado de Correos Electrónicos
 */
function initEmailSuggestions() {
    const emailInput = document.getElementById('email');
    const suggestionsContainer = document.getElementById('emailSuggestions');
    if (!emailInput || !suggestionsContainer) return;

    const domains = [
        'gmail.com',
        'hotmail.com',
        'outlook.com',
        'yahoo.com',
        'icloud.com',
        'live.com',
        'compulago.net',
        'compulago.com'
    ];

    emailInput.addEventListener('input', (e) => {
        const value = e.target.value;
        if (value.includes('@')) {
            const atIndex = value.indexOf('@');
            const userPart = value.substring(0, atIndex);
            const domainQuery = value.substring(atIndex + 1).toLowerCase();

            if (userPart.length > 0) {
                const filteredDomains = domains.filter(d => d.startsWith(domainQuery));
                if (filteredDomains.length > 0 && !(filteredDomains.length === 1 && filteredDomains[0] === domainQuery)) {
                    showSuggestions(userPart, filteredDomains);
                    return;
                }
            }
        }
        suggestionsContainer.style.display = 'none';
    });

    function showSuggestions(userPart, domainList) {
        suggestionsContainer.innerHTML = '';
        domainList.forEach(domain => {
            const div = document.createElement('div');
            div.className = 'suggestion-item';
            div.innerHTML = `${escapeText(userPart)}<span>@${escapeText(domain)}</span>`;
            div.addEventListener('mousedown', event => event.preventDefault());
            div.onclick = () => {
                emailInput.value = `${userPart}@${domain}`;
                suggestionsContainer.style.display = 'none';
                emailInput.dispatchEvent(new Event('change'));
                emailInput.focus();
            };
            suggestionsContainer.appendChild(div);
        });
        suggestionsContainer.style.display = 'block';
    }

    function escapeText(str) {
        const p = document.createElement('p');
        p.textContent = str;
        return p.innerHTML;
    }

    document.addEventListener('click', (e) => {
        if (e.target !== emailInput) {
            suggestionsContainer.style.display = 'none';
        }
    });
}

/**
 * 5. Conmutador de Modos (Radicar vs Consultar)
 */
function switchMode(mode) {
    const tabCreate = document.getElementById('tabCreate');
    const tabSearch = document.getElementById('tabSearch');
    const viewCreate = document.getElementById('viewCreate');
    const viewSearch = document.getElementById('viewSearch');

    if (!tabCreate || !tabSearch || !viewCreate || !viewSearch) return;

    const showSearch = mode === 'search';
    viewCreate.hidden = showSearch;
    viewSearch.hidden = !showSearch;
    (showSearch ? tabCreate : tabSearch).removeAttribute('aria-current');
    (showSearch ? tabSearch : tabCreate).setAttribute('aria-current', 'page');
    (showSearch ? viewSearch : viewCreate).querySelector('h1')?.focus({ preventScroll: true });
}

/**
 * 6. Consulta de Estado de PQR por Radicado o Cédula (AJAX)
 */
async function handlePqrSearch() {
    const input = document.getElementById('pqrQueryInput');
    const verificationInput = document.getElementById('pqrVerificationInput');
    const radicado = input.value.trim();
    const verification = verificationInput ? verificationInput.value.trim() : '';
    if (!radicado || !verification) return;

    const btnLookup = document.getElementById('btnLookup');
    const loadingEl = document.getElementById('searchLoading');
    const notFoundEl = document.getElementById('searchNotFound');
    const notFoundMsg = document.getElementById('searchNotFoundMsg');
    const resultsContainer = document.getElementById('searchResultsContainer');

    // UI Reset
    notFoundEl.style.display = 'none';
    resultsContainer.innerHTML = '';
    loadingEl.style.display = 'block';

    if (window.PqrLoading) {
        window.PqrLoading.setButtonLoading(btnLookup, 'Consultando...');
        window.PqrLoading.show('Consultando el estado de tu PQR...');
    }
    else {
        btnLookup.disabled = true;
    }

    try {
        const formData = new FormData();
        formData.append('radicado', radicado);
        formData.append('verification', verification);

        const res = await fetch('consultar_pqr_ajax.php', {
            method: 'POST',
            body: formData
        });

        if (!res.ok) {
            throw new Error(`HTTP ${res.status}`);
        }

        const data = await res.json();

        if (!data.success || !data.tickets || data.tickets.length === 0) {
            notFoundMsg.textContent = data.message || 'No se encontró ningún requerimiento con los datos ingresados.';
            notFoundEl.style.display = 'block';
            return;
        }

        renderPqrSearchResults(data.tickets, resultsContainer);

    } catch (err) {
        notFoundMsg.textContent = 'Ocurrió un error al comunicarse con el servidor. Intenta de nuevo.';
        notFoundEl.style.display = 'block';
    } finally {
        loadingEl.style.display = 'none';
        if (window.PqrLoading) {
            window.PqrLoading.restoreButton(btnLookup);
            window.PqrLoading.hide();
        } else {
            btnLookup.disabled = false;
        }
    }
}

function renderPqrSearchResults(tickets, container) {
    container.innerHTML = '';

    tickets.forEach(ticket => {
        let statusBadgeClass = 'bg-open';
        let statusIcon = '<span class="pulse-dot-red"></span>';
        let heroClass = 'hero-open';
        let heroIcon = '<i class="fa-solid fa-hourglass-half" style="color: #dc2626;"></i>';
        let heroTitle = 'Solicitud Recibida (Pendiente de Asignación)';
        let heroDesc = 'Tu requerimiento ha sido registrado en nuestro sistema oficial y se encuentra en cola para ser revisado por un asesor.';
        
        let step1Class = 'completed';
        let step2Class = '';
        let step3Class = '';

        if (ticket.status === 'En Proceso') {
            statusBadgeClass = 'bg-process';
            statusIcon = '<i class="fa-solid fa-clock"></i>';
            heroClass = 'hero-process';
            heroIcon = '<i class="fa-solid fa-gears" style="color: #d97706;"></i>';
            heroTitle = 'Solicitud en Gestión Activa';
            heroDesc = 'Tu requerimiento se encuentra en trámite y análisis con las áreas correspondientes para brindarte una solución oportuna.';
            step2Class = 'active';
        } else if (ticket.status === 'Resuelto') {
            statusBadgeClass = 'bg-resolved';
            statusIcon = '<i class="fa-solid fa-circle-check"></i>';
            heroClass = 'hero-resolved';
            heroIcon = '<i class="fa-solid fa-circle-check" style="color: #16a34a;"></i>';
            heroTitle = 'Solicitud Atendida y Resuelta';
            heroDesc = 'Tu solicitud ha sido atendida y solucionada formalmente por el equipo de atención al cliente de Compulago.';
            step2Class = 'completed';
            step3Class = 'completed';
        } else if (ticket.status === 'Cerrado') {
            statusBadgeClass = 'bg-danger';
            statusIcon = '<i class="fa-solid fa-circle-xmark"></i>';
            heroClass = 'hero-closed';
            heroIcon = '<i class="fa-solid fa-archive" style="color: #64748b;"></i>';
            heroTitle = 'Trámite Concluido';
            heroDesc = 'El ciclo de atención y seguimiento de esta solicitud ha finalizado.';
            step2Class = 'completed';
            step3Class = 'completed';
        }

        const card = document.createElement('div');
        card.className = 'pqr-status-card';

        // Respuesta Oficial (Si existe)
        let repliesHtml = '';
        if (ticket.replies && ticket.replies.length > 0) {
            const latestReply = ticket.replies[ticket.replies.length - 1];
            repliesHtml = `
                <div class="pqr-official-reply-card">
                    <div class="reply-card-header">
                        <div class="reply-card-title">
                            <i class="fa-solid fa-comments-dollar" style="color: #16a34a;"></i>
                            <span>Respuesta Oficial de Atención al Cliente</span>
                        </div>
                        <span class="reply-card-date">
                            <i class="fa-regular fa-clock"></i> ${escapeHtml(latestReply.date)}
                        </span>
                    </div>
                    <div class="reply-card-body">${escapeHtml(latestReply.message)}</div>
                </div>
            `;
        }

        card.innerHTML = `
            <!-- Cabecera de Identificación -->
            <div class="pqr-status-header">
                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <div class="radicado-badge-big" style="background: #f0fdf4; border: 1.5px solid #bbf7d0; padding: 5px 12px; border-radius: 8px; display: inline-flex; align-items: center; gap: 6px;">
                        <i class="fa-solid fa-hashtag" style="color: var(--compu-green-dark);"></i>
                        <span style="color: var(--compu-green-dark); font-weight: 800; font-family: monospace; font-size: 1.05rem;">${escapeHtml(ticket.radicado)}</span>
                    </div>
                    <span class="status-badge ${statusBadgeClass}" style="font-size: 0.85rem; padding: 6px 14px;">
                        ${statusIcon} ${escapeHtml(ticket.status)}
                    </span>
                    <span class="type-badge-pill" style="font-size: 0.85rem; padding: 6px 14px;">
                        ${escapeHtml(ticket.type)}
                    </span>
                </div>
                <div style="font-size: 0.82rem; color: var(--text-muted); font-weight: 600;">
                    <i class="fa-regular fa-calendar"></i> Radicado el ${escapeHtml(ticket.created_at_human)}
                </div>
            </div>

            <!-- 1. Banner Principal con Explicación Detallada del Estado -->
            <div class="status-hero-banner ${heroClass}">
                <div class="status-hero-icon">${heroIcon}</div>
                <div class="status-hero-text">
                    <h4>${escapeHtml(heroTitle)}</h4>
                    <p>${escapeHtml(heroDesc)}</p>
                </div>
            </div>

            <!-- 2. Stepper Visual del Estado -->
            <div class="pqr-stepper-track">
                <div class="stepper-step ${step1Class}">
                    <div class="stepper-dot"><i class="fa-solid fa-check"></i></div>
                    <span class="stepper-label">1. Radicado</span>
                </div>
                <div class="stepper-step ${step2Class}">
                    <div class="stepper-dot">
                        ${step2Class === 'completed' ? '<i class="fa-solid fa-check"></i>' : (step2Class === 'active' ? '<i class="fa-solid fa-ellipsis"></i>' : '2')}
                    </div>
                    <span class="stepper-label">2. En Gestión</span>
                </div>
                <div class="stepper-step ${step3Class}">
                    <div class="stepper-dot">
                        ${step3Class === 'completed' ? '<i class="fa-solid fa-check"></i>' : '3'}
                    </div>
                    <span class="stepper-label">3. Resuelto</span>
                </div>
            </div>

            <!-- 3. Respuesta Oficial (Destacada) -->
            ${repliesHtml}

            <div class="bouncy-accordion pqr-original-details">
                <details>
                    <summary>
                        <i class="fa-regular fa-file-lines bouncy-accordion-icon" aria-hidden="true"></i>
                        <span>Datos de la solicitud original</span>
                        <i class="fa-solid fa-chevron-down bouncy-accordion-chevron" aria-hidden="true"></i>
                    </summary>
                    <div class="bouncy-accordion-content">
                        <dl class="pqr-original-meta">
                            <div><dt>Titular</dt><dd>${escapeHtml(ticket.client_name)}</dd></div>
                            <div><dt>Ciudad</dt><dd>${escapeHtml(ticket.ciudad)}</dd></div>
                        </dl>
                        <div>
                            <strong>Detalle reportado</strong>
                            <p class="pqr-original-description">${escapeHtml(ticket.description || ticket.subject)}</p>
                        </div>
                    </div>
                </details>
            </div>
        `;

        container.appendChild(card);
    });
}

function escapeHtml(str) {
    if (!str) return '';
    const p = document.createElement('p');
    p.textContent = str;
    return p.innerHTML;
}
