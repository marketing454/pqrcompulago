<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/ticket_queue.php';
require_admin(permission: 'tickets.read');

$page_title = "Solicitudes";

// Filtros
$status_filter = trim(is_string($_GET['status'] ?? null) ? $_GET['status'] : '');
$type_filter = trim(is_string($_GET['type'] ?? null) ? $_GET['type'] : '');
$search_query = trim(is_string($_GET['search'] ?? null) ? $_GET['search'] : '');
$queue = match ($_GET['queue'] ?? '') {
    'pending' => 'pending',
    'overdue' => 'overdue',
    default => '',
};
$default_sort = $queue === '' ? 'newest' : 'oldest';
$sort = match ($_GET['sort'] ?? '') {
    'oldest' => 'oldest',
    'newest' => 'newest',
    default => $default_sort,
};
$page_size = match ($_GET['per_page'] ?? '') {
    '30' => 30,
    '60' => 60,
    default => 15,
};
$requested_page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
$is_ajax = ($_GET['ajax'] ?? '') === '1';

$where = ' WHERE 1=1';
$params = [];

if ($queue !== '') {
    $where .= ' AND ' . ($queue === 'overdue' ? PQR_OVERDUE_SQL : PQR_PENDING_SQL);
}
if ($status_filter !== '') {
    $where .= ' AND status = ?';
    $params[] = $status_filter;
}
if ($type_filter !== '') {
    $where .= ' AND type = ?';
    $params[] = $type_filter;
}
if ($search_query !== '') {
    $where .= ' AND (radicado LIKE ? OR client_name LIKE ? OR client_email LIKE ? OR client_document LIKE ? OR subject LIKE ?)';
    $search_term = "%$search_query%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
}

$count_stmt = $pdo->prepare('SELECT COUNT(*) FROM tickets' . $where);
$count_stmt->execute($params);
$total = (int)$count_stmt->fetchColumn();
$last_page = max(1, (int)ceil($total / $page_size));
$page = min($requested_page, $last_page);
$offset = ($page - 1) * $page_size;
$direction = $sort === 'oldest' ? 'ASC' : 'DESC';
$stmt = $pdo->prepare('SELECT id, radicado, status, client_name, client_email, type, ciudad, department, subject, created_at
    FROM tickets' . $where . " ORDER BY created_at $direction, id $direction LIMIT $page_size OFFSET $offset");
$stmt->execute($params);
$tickets = $stmt->fetchAll();

$filters = array_filter([
    'queue' => $queue, 'search' => $search_query, 'status' => $status_filter, 'type' => $type_filter,
    'sort' => $sort !== $default_sort ? $sort : '', 'per_page' => $page_size !== 15 ? $page_size : '',
], static fn($value) => $value !== '');

function ticketPageUrl(array $filters, int $page): string
{
    if ($page > 1) {
        $filters['page'] = $page;
    }
    return 'tickets.php' . ($filters ? '?' . http_build_query($filters, '', '&', PHP_QUERY_RFC3986) : '');
}

function renderTicketPagination(int $total, int $page, int $last_page, int $offset, int $shown, array $filters): string
{
    if ($total === 0) {
        return '';
    }
    ob_start();
    ?>
    <nav class="ticket-pagination" aria-label="Páginas de solicitudes">
        <p><?= $offset + 1 ?>–<?= $offset + $shown ?> de <?= $total ?> solicitudes</p>
        <?php if ($last_page > 1): ?>
            <div class="ticket-page-actions">
                <?php if ($page > 1): ?><a class="btn btn-outline" rel="prev" href="<?= htmlspecialchars(ticketPageUrl($filters, $page - 1)) ?>">Anterior</a><?php endif; ?>
                <span aria-current="page">Página <?= $page ?> de <?= $last_page ?></span>
                <?php if ($page < $last_page): ?><a class="btn btn-outline" rel="next" href="<?= htmlspecialchars(ticketPageUrl($filters, $page + 1)) ?>">Siguiente</a><?php endif; ?>
            </div>
        <?php endif; ?>
    </nav>
    <?php
    return ob_get_clean();
}

// Función para renderizar filas de tickets (Estado en 2da columna, Radicado clickeable)
function renderTicketRows($tickets) {
    ob_start();
    if (!empty($tickets)):
        foreach($tickets as $ticket): 
            $status_class = 'bg-open';
            if ($ticket['status'] == 'En Proceso') $status_class = 'bg-process';
            elseif ($ticket['status'] == 'Resuelto') $status_class = 'bg-resolved';
            elseif ($ticket['status'] == 'Cerrado') $status_class = 'bg-danger';
        ?>
        <tr role="row" data-ticket-row>
            <!-- 1. Radicado (Clickeable a la gestión) -->
            <td role="cell" data-label="Radicado" style="white-space: nowrap !important;">
                <a href="view_ticket.php?id=<?php echo $ticket['id']; ?>" class="radicado-link" data-ticket-preview aria-haspopup="dialog" aria-label="Ver resumen de <?php echo htmlspecialchars($ticket['radicado']); ?>">
                    <span class="radicado-code-pill">
                        <?php echo htmlspecialchars($ticket['radicado']); ?>
                    </span>
                </a>
            </td>

            <!-- 2. Estado (2do lugar permanente) -->
            <td role="cell" data-label="Estado" style="white-space: nowrap !important;">
                <span class="status-badge <?php echo $status_class; ?>">
                    <?php if ($ticket['status'] == 'Abierto'): ?>
                        <span class="pulse-dot-red"></span>
                    <?php endif; ?>
                    <?php echo htmlspecialchars($ticket['status']); ?>
                </span>
            </td>

            <!-- 3. Cliente -->
            <td role="cell" data-label="Cliente">
                <div style="display: flex; align-items: center; gap: 8px; max-width: 190px;">
                    <div class="avatar-circle" style="width: 30px; height: 30px; font-size: 0.78rem;">
                        <?php echo htmlspecialchars(mb_strtoupper(mb_substr($ticket['client_name'], 0, 1))); ?>
                    </div>
                    <div style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                        <strong style="color: var(--text-dark); font-size: 0.86rem; display: block; overflow: hidden; text-overflow: ellipsis;" title="<?php echo htmlspecialchars($ticket['client_name']); ?>"><?php echo htmlspecialchars($ticket['client_name']); ?></strong>
                        <span style="font-size: 0.72rem; color: var(--text-muted); display: block; overflow: hidden; text-overflow: ellipsis;" title="<?php echo htmlspecialchars($ticket['client_email']); ?>"><?php echo htmlspecialchars($ticket['client_email']); ?></span>
                    </div>
                </div>
            </td>

            <!-- 4. Tipo -->
            <td role="cell" data-label="Tipo" style="white-space: nowrap !important;">
                <span class="type-badge-pill" style="font-size: 0.78rem; padding: 3px 10px;">
                    <?php echo htmlspecialchars($ticket['type']); ?>
                </span>
            </td>

            <!-- 5. Ubicación -->
            <td role="cell" data-label="Ubicación" style="white-space: nowrap !important; font-size: 0.82rem; color: var(--text-secondary);">
                <?php echo htmlspecialchars($ticket['ciudad'] ?: ($ticket['department'] ?: 'N/A')); ?>
            </td>

            <!-- 6. Asunto / Requerimiento (Acotado) -->
            <td role="cell" data-label="Asunto" style="max-width: 200px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; font-size: 0.84rem;" title="<?php echo htmlspecialchars($ticket['subject']); ?>">
                <?php echo htmlspecialchars($ticket['subject']); ?>
            </td>

            <!-- 7. Fecha -->
            <td role="cell" data-label="Fecha" style="white-space: nowrap !important; font-size: 0.78rem; color: var(--text-muted);">
                <?php echo date('d/m/Y H:i', strtotime($ticket['created_at'])); ?>
            </td>

            <!-- 8. Acción (Icono de Gestión Directo) -->
            <td role="cell" data-label="Acción" class="ticket-cell-action nowrap-cell">
                <a href="view_ticket.php?id=<?php echo $ticket['id']; ?>" class="btn-action-icon" data-ticket-preview aria-haspopup="dialog" aria-label="Abrir vista rápida de <?php echo htmlspecialchars($ticket['radicado']); ?>">
                    <i class="fa-solid fa-eye" aria-hidden="true"></i>
                </a>
            </td>
        </tr>
        <?php endforeach;
    else: ?>
        <tr role="row">
            <td role="cell" data-label="Radicado" colspan="8" style="text-align: center; padding: 3.5rem 1rem; color: var(--text-muted);">
                <i class="fa-solid fa-inbox" style="font-size: 2.2rem; color: var(--border-color); margin-bottom: 12px; display: block;"></i>
                <div style="font-weight: 700; font-size: 1rem; color: var(--text-dark); margin-bottom: 4px;">No se encontraron requerimientos</div>
                <div style="font-size: 0.84rem;">Intenta ajustando los filtros de búsqueda o el estado.</div>
            </td>
        </tr>
    <?php endif;
    return ob_get_clean();
}

// Si la petición es por AJAX, devolver JSON y salir
if ($is_ajax) {
    header('Content-Type: application/json');
    echo json_encode([
        'success' => true,
        'count' => $total,
        'html' => renderTicketRows($tickets),
        'pagination' => renderTicketPagination($total, $page, $last_page, $offset, count($tickets), $filters),
        'url' => ticketPageUrl($filters, $page),
    ]);
    exit;
}

$tipos_disponibles = [
    'Petición',
    'Consultas',
    'Quejas',
    'Reclamos',
    'Garantía',
    'Derecho de Retracto',
    'Reversión del Pago',
    'Otros',
    'Cotización'
];

include 'layouts/head.php';
include 'layouts/sidebar.php';
?>

<main class="main-content">
    <?php include 'layouts/topnav.php'; ?>

    <div class="admin-intro">
        <nav class="ticket-queues" aria-label="Vistas de solicitudes">
            <?php foreach (['' => 'Todas', 'pending' => 'Pendientes', 'overdue' => 'Más de 48 h'] as $key => $label): ?>
                <a href="<?= htmlspecialchars(ticketPageUrl($key === '' ? [] : ['queue' => $key], 1)) ?>"<?= $queue === $key ? ' aria-current="page"' : '' ?>><?= $label ?></a>
            <?php endforeach; ?>
        </nav>
    </div>
    <div class="card filter-panel">
        <form id="filtersForm" class="filters-bar" method="get" action="tickets.php">
            <?php if ($queue !== ''): ?><input type="hidden" name="queue" value="<?= $queue ?>"><?php endif; ?>
            <div class="filter-field filter-search">
                <label for="searchInput">Buscar solicitudes</label>
                <input type="search" id="searchInput" name="search" class="form-control" placeholder="Ej. PQR-2026-12345678" value="<?= htmlspecialchars($search_query) ?>" autocomplete="off">
                <span id="searchSpinner" hidden aria-hidden="true"><i class="fa-solid fa-circle-notch fa-spin"></i></span>
            </div>
            <div class="filter-field">
                <label for="statusSelect">Estado</label>
                <select id="statusSelect" name="status" class="form-control">
                    <option value="">Todos</option>
                    <?php foreach ($queue === '' ? ['Abierto', 'En Proceso', 'Resuelto', 'Cerrado'] : ['Abierto', 'En Proceso'] as $status): ?>
                        <option value="<?= $status ?>"<?= $status_filter === $status ? ' selected' : '' ?>><?= $status ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-field">
                <label for="typeSelect">Tipo</label>
                <select id="typeSelect" name="type" class="form-control">
                    <option value="">Todos</option>
                    <?php foreach ($tipos_disponibles as $type): ?>
                        <option value="<?= htmlspecialchars($type) ?>"<?= $type_filter === $type ? ' selected' : '' ?>><?= htmlspecialchars($type) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-field">
                <label for="sortSelect">Orden</label>
                <select id="sortSelect" name="sort" class="form-control">
                    <option value="newest"<?= $sort === 'newest' ? ' selected' : '' ?>>Más recientes</option>
                    <option value="oldest"<?= $sort === 'oldest' ? ' selected' : '' ?>>Más antiguas</option>
                </select>
            </div>
            <div class="filter-field">
                <label for="pageSizeSelect">Por página</label>
                <select id="pageSizeSelect" name="per_page" class="form-control">
                    <?php foreach ([15, 30, 60] as $size): ?>
                        <option value="<?= $size ?>"<?= $size === $page_size ? ' selected' : '' ?>><?= $size ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary">Buscar</button>
            <a href="<?= htmlspecialchars(ticketPageUrl($queue === '' ? [] : ['queue' => $queue], 1)) ?>" id="clearBtn" class="btn btn-outline"<?= count($filters) > ($queue === '' ? 0 : 1) ? '' : ' hidden' ?>>Limpiar</a>
            <span class="filter-result" role="status"><strong id="resultsCount"><?= $total ?></strong> solicitudes</span>
        </form>
    </div>
    <p id="filter-error" class="admin-empty" role="status" hidden>No se pudieron actualizar los resultados. Intenta buscar de nuevo.</p>
    <div class="card-table" role="region" aria-label="Solicitudes encontradas" tabindex="0">
        <table role="table" class="ticket-table mobile-table">
            <thead role="rowgroup"><tr role="row"><th role="columnheader" scope="col">Radicado</th><th role="columnheader" scope="col">Estado</th><th role="columnheader" scope="col">Cliente</th><th role="columnheader" scope="col">Tipo</th><th role="columnheader" scope="col">Ubicación</th><th role="columnheader" scope="col">Asunto</th><th role="columnheader" scope="col">Fecha</th><th role="columnheader" scope="col">Acción</th></tr></thead>
            <tbody role="rowgroup" id="ticketsTbody"><?= renderTicketRows($tickets) ?></tbody>
        </table>
    </div>
    <div id="ticketPagination"><?= renderTicketPagination($total, $page, $last_page, $offset, count($tickets), $filters) ?></div>
    <?php include __DIR__ . '/layouts/ticket_drawer.php'; ?>
<script data-admin-page-script>
(() => {
    let debounceTimer = null;
    let filterRequest;

    const filtersForm = document.getElementById('filtersForm');
    const searchInput = document.getElementById('searchInput');
    const clearBtn = document.getElementById('clearBtn');
    const ticketsTbody = document.getElementById('ticketsTbody');
    const pagination = document.getElementById('ticketPagination');
    const resultsCount = document.getElementById('resultsCount');
    const searchSpinner = document.getElementById('searchSpinner');
    const filterError = document.getElementById('filter-error');

    // Función principal para aplicar filtros por AJAX
    function applyFilters() {
        clearTimeout(debounceTimer);
        filterRequest?.abort();
        const request = new AbortController();
        filterRequest = request;

        searchSpinner.hidden = false;
        filterError.hidden = true;
        ticketsTbody.setAttribute('aria-busy', 'true');
        ticketsTbody.style.opacity = '0.5';

        const params = new URLSearchParams(new FormData(filtersForm));
        params.set('ajax', '1');

        fetch(`tickets.php?${params.toString()}`, { signal: request.signal })
            .then(response => {
                if (!response.ok) throw new Error('Filter request failed');
                return response.json();
            })
            .then(data => {
                if (!data.success) throw new Error('Filter response failed');
                if (!request.signal.aborted) {
                    ticketsTbody.innerHTML = data.html;
                    resultsCount.textContent = data.count;
                    pagination.innerHTML = data.pagination;
                    history.replaceState(null, '', data.url);
                    clearBtn.hidden = data.url === clearBtn.getAttribute('href');
                }
            })
            .catch(() => {
                if (!request.signal.aborted) filterError.hidden = false;
            })
            .finally(() => {
                if (request.signal.aborted) return;
                searchSpinner.hidden = true;
                ticketsTbody.removeAttribute('aria-busy');
                ticketsTbody.style.opacity = '1';
            });
    }

    // Event listener para buscador con Debounce (280ms)
    searchInput.addEventListener('input', () => {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => {
            applyFilters();
        }, 280);
    });

    filtersForm.addEventListener('change', event => {
        if (event.target instanceof HTMLSelectElement) applyFilters();
    });
    filtersForm.addEventListener('submit', event => {
        event.preventDefault();
        applyFilters();
    });

    document.addEventListener('pqr:moduleleave', () => {
        clearTimeout(debounceTimer);
        filterRequest?.abort();
    }, { once: true });
})();
</script>
<?php include 'layouts/footer.php'; ?>
