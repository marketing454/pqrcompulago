<?php

const PQR_PENDING_SQL = "status IN ('Abierto', 'En Proceso')";
const PQR_OVERDUE_SQL = PQR_PENDING_SQL . ' AND created_at < DATE_SUB(NOW(), INTERVAL 48 HOUR)';
