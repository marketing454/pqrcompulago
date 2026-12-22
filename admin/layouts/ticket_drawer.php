<dialog class="ticket-drawer" id="ticket-preview" aria-labelledby="ticket-preview-title">
    <header class="ticket-drawer-header">
        <h2 id="ticket-preview-title">Vista rápida de solicitud</h2>
        <form method="dialog">
            <button class="btn btn-action-icon" type="submit" aria-label="Cerrar vista rápida" autofocus>
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </form>
    </header>
    <div class="ticket-drawer-body">
        <p class="ticket-drawer-message" role="status" aria-live="polite"></p>
        <div data-ticket-content></div>
    </div>
    <footer class="ticket-drawer-footer">
        <a class="btn btn-primary" href="tickets.php" data-ticket-full-link>Ir a la ficha completa <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
    </footer>
</dialog>
