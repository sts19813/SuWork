@extends('layouts.app')

@section('title', 'Corte de mantenimiento | SuWork')

@section('content')
    <div class="maintenance-module maintenance-cuts py-8">
        @php
            $activeCutTab = match (true) {
                $errors->any() => 'pending',
                session('success') || request('tab') === 'historial' => 'history',
                request('tab') === 'sin-costo' => 'zero-cost',
                default => 'pending',
            };
            $showPending = $activeCutTab === 'pending';
            $showZeroCost = $activeCutTab === 'zero-cost';
            $showHistory = $activeCutTab === 'history';
        @endphp
        <div class="cut-heading">
            <div>
                <div class="cut-eyebrow">Mantenimiento</div>
                <h1 class="cut-title">Corte de mantenimiento</h1>
                <p class="cut-subtitle">Selecciona tickets completados, revisa sus costos acumulados y registra el pago en un solo paso.</p>
            </div>
            <a href="{{ route('maintenance.index', ['tab' => 'completados']) }}" class="maintenance-plain-btn">
                <i class="bi bi-check2-circle"></i> Ver tickets completados
            </a>
        </div>

        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger mb-4">
                <strong>No se pudo registrar el pago.</strong>
                <div>{{ $errors->first() }}</div>
            </div>
        @endif

        <div class="cut-metrics">
            <article class="cut-metric">
                <span class="cut-metric-icon is-blue"><i class="bi bi-ticket-perforated"></i></span>
                <span><small>Por pagar</small><strong>{{ $tickets->count() }} tickets</strong></span>
            </article>
            <article class="cut-metric">
                <span class="cut-metric-icon is-purple"><i class="bi bi-hammer"></i></span>
                <span><small>Mano de obra pendiente</small><strong>${{ number_format($pendingTotals['labor'], 2) }}</strong></span>
            </article>
            <article class="cut-metric">
                <span class="cut-metric-icon is-amber"><i class="bi bi-box-seam"></i></span>
                <span><small>Materiales pendientes</small><strong>${{ number_format($pendingTotals['materials'], 2) }}</strong></span>
            </article>
            <article class="cut-metric">
                <span class="cut-metric-icon is-green"><i class="bi bi-cash-coin"></i></span>
                <span><small>Histórico pagado</small><strong>${{ number_format($paidGrandTotal, 2) }}</strong></span>
            </article>
        </div>

        <div class="cut-tabs" role="tablist" aria-label="Secciones del corte de mantenimiento">
            <button class="cut-tab {{ $showPending ? 'active' : '' }}" id="pending-tab" data-bs-toggle="tab"
                data-bs-target="#pending-pane" type="button" role="tab" aria-controls="pending-pane"
                aria-selected="{{ $showPending ? 'true' : 'false' }}">
                <i class="bi bi-list-check"></i>
                Pendientes de pago
                <span>{{ $tickets->count() }}</span>
            </button>
            <button class="cut-tab {{ $showZeroCost ? 'active' : '' }}" id="zero-cost-tab" data-bs-toggle="tab"
                data-bs-target="#zero-cost-pane" type="button" role="tab" aria-controls="zero-cost-pane"
                aria-selected="{{ $showZeroCost ? 'true' : 'false' }}">
                <i class="bi bi-slash-circle"></i>
                Tickets sin costo
                <span>{{ $zeroCostTickets->count() }}</span>
            </button>
            <button class="cut-tab {{ $showHistory ? 'active' : '' }}" id="history-tab" data-bs-toggle="tab"
                data-bs-target="#history-pane" type="button" role="tab" aria-controls="history-pane"
                aria-selected="{{ $showHistory ? 'true' : 'false' }}">
                <i class="bi bi-clock-history"></i>
                Historial de cortes
                <span>{{ $cuts->total() }}</span>
            </button>
        </div>

        <div class="tab-content">
        <div class="tab-pane fade {{ $showPending ? 'show active' : '' }}" id="pending-pane" role="tabpanel" aria-labelledby="pending-tab" tabindex="0">
        <section class="cut-panel">
            <div class="cut-panel-heading">
                <div>
                    <h2>Tickets listos para pago</h2>
                    <p>Los importes ya incluyen todos los costos. Cada corte solo puede incluir tickets del mismo técnico.</p>
                </div>
                @if ($tickets->isNotEmpty())
                    <button type="button" class="cut-select-all-button" id="selectAllVisible" data-cut-select-all="maintenanceCutForm">
                        <i class="bi bi-check2-square"></i> Seleccionar visibles
                    </button>
                @endif
            </div>

            @if ($tickets->isEmpty())
                <div class="cut-empty">
                    <span><i class="bi bi-check-circle"></i></span>
                    <h3>Todo está al día</h3>
                    <p>No hay tickets completados pendientes de pago.</p>
                </div>
            @else
                <form method="POST" action="{{ route('maintenance-cuts.store') }}" id="maintenanceCutForm"
                    data-cut-form data-cut-confirm="¿Confirmas el pago de :count ticket(s)? Después del pago sus costos no podrán modificarse."
                    data-cut-submitting-label="Registrando pago...">
                    @csrf
                    <div class="cut-workspace">
                    <div class="cut-table-column">
                    <div class="cut-filters" aria-label="Filtros de tickets para corte">
                        <label class="cut-filter-field">
                            <span>Propiedad</span>
                            <select class="form-select" id="cutPropertyFilter" aria-label="Filtrar tickets por propiedad" data-cut-property-filter
                                data-control="select2" data-placeholder="Todas las propiedades">
                                <option value="all">Todas las propiedades</option>
                                @foreach ($propertyOptions as $property)
                                    <option value="{{ $property->id }}">
                                        {{ $property->internal_name }}{{ $property->internal_reference ? ' · '.$property->internal_reference : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </label>
                        <label class="cut-filter-field">
                            <span>Proveedor / técnico</span>
                            <select class="form-select" id="cutTechnicianFilter" aria-label="Filtrar tickets por proveedor o técnico" data-cut-technician-filter
                                data-control="select2" data-placeholder="Todos los proveedores / técnicos">
                                <option value="all">Todos los proveedores / técnicos</option>
                                @foreach ($technicianOptions as $technician)
                                    <option value="{{ $technician['key'] }}">{{ $technician['name'] }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="cut-filter-field is-search">
                            <span>Buscar</span>
                            <div class="cut-search-box">
                                <i class="bi bi-search"></i>
                                <input class="form-control" id="cutTicketSearch" type="search" data-cut-search
                                    placeholder="Buscar folio, ticket, propiedad, técnico..."
                                    aria-label="Buscar tickets en tiempo real" autocomplete="off">
                            </div>
                        </label>
                        <div class="cut-selection">
                            <span class="cut-filter-count" id="cutFilterCount" data-cut-filter-count>{{ $tickets->count() }} tickets</span>
                            <span data-cut-selection-label role="status">0 seleccionados</span>
                            <button type="button" class="cut-clear-all" data-cut-clear-all disabled>Desmarcar todos</button>
                        </div>
                    </div>
                    <div class="table-responsive cut-table-wrap">
                        <table class="table cut-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th class="cut-check-column"><span class="visually-hidden">Seleccionar</span></th>
                                    <th>Ticket</th>
                                    <th>Propiedad</th>
                                    <th>Técnico</th>
                                    <th>Fecha de alta</th>
                                    <th>Fecha de completado</th>
                                    <th class="text-end">Mano de obra</th>
                                    <th class="text-end">Materiales</th>
                                    <th class="text-end">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($tickets as $ticket)
                                    @php
                                        $labor = (float) ($ticket->labor_total ?? 0);
                                        $materials = (float) ($ticket->material_total ?? 0);
                                        $grand = (float) ($ticket->grand_total ?? 0);
                                        $searchText = collect([
                                            $ticket->display_reference,
                                            $ticket->title,
                                            $ticket->property?->internal_name,
                                            $ticket->property?->internal_reference,
                                            $ticket->currentProvider?->name ?? 'Sin técnico asignado',
                                            $ticket->created_at?->format('d/m/Y H:i'),
                                            $ticket->completed_at?->format('d/m/Y H:i'),
                                            number_format($grand, 2),
                                        ])->filter()->implode(' ');
                                    @endphp
                                    <tr class="cut-ticket-row" data-property-id="{{ $ticket->property_id }}" data-technician-key="{{ $ticket->current_provider_id ? 'technician-'.$ticket->current_provider_id : 'unassigned' }}" data-search="{{ $searchText }}">
                                        <td class="cut-check-column">
                                            <input class="form-check-input cut-ticket-checkbox" type="checkbox"
                                                name="ticket_ids[]" value="{{ $ticket->id }}"
                                                data-labor="{{ $labor }}" data-materials="{{ $materials }}" data-grand="{{ $grand }}"
                                                data-technician-key="{{ $ticket->current_provider_id ? 'technician-'.$ticket->current_provider_id : 'unassigned' }}"
                                                data-technician-name="{{ $ticket->currentProvider?->name ?? 'Sin técnico asignado' }}"
                                                aria-label="Seleccionar ticket {{ $ticket->display_reference }}">
                                        </td>
                                        <td>
                                            <a class="cut-ticket-link" href="{{ route('maintenance.show', $ticket) }}">
                                                <strong>#{{ $ticket->display_reference }}</strong>
                                                <span>{{ $ticket->title }}</span>
                                            </a>
                                        </td>
                                        <td>
                                            <strong class="d-block">{{ $ticket->property?->internal_name ?? '-' }}</strong>
                                            <small class="text-muted">{{ $ticket->property?->internal_reference ?: 'Sin referencia' }}</small>
                                        </td>
                                        <td><span class="cut-technician-name">{{ $ticket->currentProvider?->name ?? 'Sin técnico asignado' }}</span></td>
                                        <td class="cut-ticket-date">
                                            <span>{{ $ticket->created_at?->format('d/m/Y') ?: '-' }}</span>
                                            <small>{{ $ticket->created_at?->format('H:i') ?: '' }}</small>
                                        </td>
                                        <td class="cut-ticket-date">
                                            <span>{{ $ticket->completed_at?->format('d/m/Y') ?: '-' }}</span>
                                            <small>{{ $ticket->completed_at?->format('H:i') ?: '' }}</small>
                                        </td>
                                        <td class="text-end text-nowrap">${{ number_format($labor, 2) }}</td>
                                        <td class="text-end text-nowrap">${{ number_format($materials, 2) }}</td>
                                        <td class="text-end text-nowrap fw-bold">${{ number_format($grand, 2) }}</td>
                                    </tr>
                                @endforeach
                                <tr class="cut-filter-empty d-none" id="cutFilterEmpty" data-cut-filter-empty>
                                    <td colspan="9" class="text-center py-10">
                                        <span><i class="bi bi-search"></i></span>
                                        <strong>No hay tickets que coincidan con el filtro.</strong>
                                        <small>Ajusta la propiedad o el texto de búsqueda.</small>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    </div>

                    <aside class="cut-summary-card" id="cutPaymentBar" aria-live="polite">
                        <div class="cut-summary-heading">
                            <span class="cut-summary-icon"><i class="bi bi-receipt-cutoff"></i></span>
                            <div>
                                <small>Resumen del corte</small>
                                <h3>Pago seleccionado</h3>
                            </div>
                        </div>
                        <div class="cut-summary-count">
                            <span><strong id="selectedCount" data-cut-selected-count>0</strong> tickets seleccionados</span>
                            <i class="bi bi-check2-square"></i>
                        </div>
                        <div class="cut-summary-lines">
                            <div><span>Técnico</span><strong id="selectedTechnician" data-cut-selected-technician>Sin seleccionar</strong></div>
                            <div><span>Mano de obra</span><strong id="selectedLabor" data-cut-selected-labor>$0.00</strong></div>
                            <div><span>Materiales</span><strong id="selectedMaterials" data-cut-selected-materials>$0.00</strong></div>
                            <div class="cut-summary-total"><span>Total a pagar</span><strong id="selectedGrand" data-cut-selected-grand>$0.00</strong></div>
                        </div>
                        <p class="cut-summary-note"><i class="bi bi-lock"></i> Al pagar, los costos seleccionados quedarán cerrados.</p>
                        <button class="maintenance-primary-btn cut-pay-button" type="submit" id="paySelectedButton" data-cut-submit disabled>
                            <i class="bi bi-lock-fill"></i> Pagar seleccionados
                        </button>
                    </aside>
                    </div>
                </form>
            @endif
        </section>
        </div>

        <div class="tab-pane fade {{ $showZeroCost ? 'show active' : '' }}" id="zero-cost-pane" role="tabpanel" aria-labelledby="zero-cost-tab" tabindex="0">
        <section class="cut-panel">
            <div class="cut-panel-heading">
                <div>
                    <h2>Tickets sin costo</h2>
                    <p>Tickets completados con total $0.00. Ciérralos en un corte sin valor para conservar el registro sin mezclarlos con pagos pendientes.</p>
                </div>
                @if ($zeroCostTickets->isNotEmpty())
                    <button type="button" class="cut-select-all-button" data-cut-select-all="zeroCostCutForm">
                        <i class="bi bi-check2-square"></i> Seleccionar visibles
                    </button>
                @endif
            </div>

            @if ($zeroCostTickets->isEmpty())
                <div class="cut-empty is-compact">
                    <span><i class="bi bi-check-circle"></i></span>
                    <h3>No hay tickets sin costo</h3>
                    <p>Cuando un ticket completado cierre en $0.00 aparecerá en esta sección.</p>
                </div>
            @else
                <form method="POST" action="{{ route('maintenance-cuts.store') }}" id="zeroCostCutForm"
                    data-cut-form data-cut-confirm="¿Confirmas el cierre sin costo de :count ticket(s)?"
                    data-cut-submitting-label="Cerrando corte...">
                    @csrf
                    <div class="cut-workspace">
                    <div class="cut-table-column">
                    <div class="cut-filters" aria-label="Filtros de tickets sin costo">
                        <label class="cut-filter-field">
                            <span>Propiedad</span>
                            <select class="form-select" aria-label="Filtrar tickets sin costo por propiedad" data-cut-property-filter
                                data-control="select2" data-placeholder="Todas las propiedades">
                                <option value="all">Todas las propiedades</option>
                                @foreach ($zeroCostPropertyOptions as $property)
                                    <option value="{{ $property->id }}">
                                        {{ $property->internal_name }}{{ $property->internal_reference ? ' · '.$property->internal_reference : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </label>
                        <label class="cut-filter-field">
                            <span>Proveedor / técnico</span>
                            <select class="form-select" aria-label="Filtrar tickets sin costo por proveedor o técnico" data-cut-technician-filter
                                data-control="select2" data-placeholder="Todos los proveedores / técnicos">
                                <option value="all">Todos los proveedores / técnicos</option>
                                @foreach ($zeroCostTechnicianOptions as $technician)
                                    <option value="{{ $technician['key'] }}">{{ $technician['name'] }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="cut-filter-field is-search">
                            <span>Buscar</span>
                            <div class="cut-search-box">
                                <i class="bi bi-search"></i>
                                <input class="form-control" type="search" data-cut-search
                                    placeholder="Buscar folio, ticket, propiedad, técnico..."
                                    aria-label="Buscar tickets sin costo en tiempo real" autocomplete="off">
                            </div>
                        </label>
                        <div class="cut-selection">
                            <span class="cut-filter-count" data-cut-filter-count>{{ $zeroCostTickets->count() }} tickets</span>
                            <span data-cut-selection-label role="status">0 seleccionados</span>
                            <button type="button" class="cut-clear-all" data-cut-clear-all disabled>Desmarcar todos</button>
                        </div>
                    </div>
                    <div class="table-responsive cut-table-wrap">
                    <table class="table cut-table align-middle mb-0">
                        <thead>
                            <tr>
                                <th class="cut-check-column"><span class="visually-hidden">Seleccionar</span></th>
                                <th>Ticket</th>
                                <th>Propiedad</th>
                                <th>Técnico</th>
                                <th>Fecha de alta</th>
                                <th>Fecha de completado</th>
                                <th class="text-end">Mano de obra</th>
                                <th class="text-end">Materiales</th>
                                <th class="text-end">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($zeroCostTickets as $ticket)
                                @php
                                    $labor = (float) ($ticket->labor_total ?? 0);
                                    $materials = (float) ($ticket->material_total ?? 0);
                                    $grand = (float) ($ticket->grand_total ?? 0);
                                    $searchText = collect([
                                        $ticket->display_reference,
                                        $ticket->title,
                                        $ticket->property?->internal_name,
                                        $ticket->property?->internal_reference,
                                        $ticket->currentProvider?->name ?? 'Sin técnico asignado',
                                        $ticket->created_at?->format('d/m/Y H:i'),
                                        $ticket->completed_at?->format('d/m/Y H:i'),
                                    ])->filter()->implode(' ');
                                @endphp
                                <tr class="cut-ticket-row" data-property-id="{{ $ticket->property_id }}" data-technician-key="{{ $ticket->current_provider_id ? 'technician-'.$ticket->current_provider_id : 'unassigned' }}" data-search="{{ $searchText }}">
                                    <td class="cut-check-column">
                                        <input class="form-check-input cut-ticket-checkbox" type="checkbox"
                                            name="ticket_ids[]" value="{{ $ticket->id }}"
                                            data-labor="{{ $labor }}" data-materials="{{ $materials }}" data-grand="{{ $grand }}"
                                            data-technician-key="{{ $ticket->current_provider_id ? 'technician-'.$ticket->current_provider_id : 'unassigned' }}"
                                            data-technician-name="{{ $ticket->currentProvider?->name ?? 'Sin técnico asignado' }}"
                                            aria-label="Seleccionar ticket sin costo {{ $ticket->display_reference }}">
                                    </td>
                                    <td>
                                        <a class="cut-ticket-link" href="{{ route('maintenance.show', $ticket) }}">
                                            <strong>#{{ $ticket->display_reference }}</strong>
                                            <span>{{ $ticket->title }}</span>
                                        </a>
                                    </td>
                                    <td>
                                        <strong class="d-block">{{ $ticket->property?->internal_name ?? '-' }}</strong>
                                        <small class="text-muted">{{ $ticket->property?->internal_reference ?: 'Sin referencia' }}</small>
                                    </td>
                                    <td><span class="cut-technician-name">{{ $ticket->currentProvider?->name ?? 'Sin técnico asignado' }}</span></td>
                                    <td class="cut-ticket-date">
                                        <span>{{ $ticket->created_at?->format('d/m/Y') ?: '-' }}</span>
                                        <small>{{ $ticket->created_at?->format('H:i') ?: '' }}</small>
                                    </td>
                                    <td class="cut-ticket-date">
                                        <span>{{ $ticket->completed_at?->format('d/m/Y') ?: '-' }}</span>
                                        <small>{{ $ticket->completed_at?->format('H:i') ?: '' }}</small>
                                    </td>
                                    <td class="text-end text-nowrap">${{ number_format($labor, 2) }}</td>
                                    <td class="text-end text-nowrap">${{ number_format($materials, 2) }}</td>
                                    <td class="text-end text-nowrap fw-bold">${{ number_format($grand, 2) }}</td>
                                </tr>
                            @endforeach
                            <tr class="cut-filter-empty d-none" data-cut-filter-empty>
                                <td colspan="9" class="text-center py-10">
                                    <span><i class="bi bi-search"></i></span>
                                    <strong>No hay tickets que coincidan con el filtro.</strong>
                                    <small>Ajusta la propiedad o el texto de búsqueda.</small>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    </div>
                    </div>

                    <aside class="cut-summary-card" aria-live="polite">
                        <div class="cut-summary-heading">
                            <span class="cut-summary-icon"><i class="bi bi-receipt-cutoff"></i></span>
                            <div>
                                <small>Resumen del corte</small>
                                <h3>Cierre sin costo</h3>
                            </div>
                        </div>
                        <div class="cut-summary-count">
                            <span><strong data-cut-selected-count>0</strong> tickets seleccionados</span>
                            <i class="bi bi-check2-square"></i>
                        </div>
                        <div class="cut-summary-lines">
                            <div><span>Técnico</span><strong data-cut-selected-technician>Sin seleccionar</strong></div>
                            <div><span>Mano de obra</span><strong data-cut-selected-labor>$0.00</strong></div>
                            <div><span>Materiales</span><strong data-cut-selected-materials>$0.00</strong></div>
                            <div class="cut-summary-total"><span>Total del corte</span><strong data-cut-selected-grand>$0.00</strong></div>
                        </div>
                        <p class="cut-summary-note"><i class="bi bi-lock"></i> Al cerrar, los tickets quedarán registrados en historial con valor $0.00.</p>
                        <button class="maintenance-primary-btn cut-pay-button" type="submit" data-cut-submit disabled>
                            <i class="bi bi-check2-circle"></i> Cerrar seleccionados
                        </button>
                    </aside>
                    </div>
                </form>
            @endif
        </section>
        </div>

        <div class="tab-pane fade {{ $showHistory ? 'show active' : '' }}" id="history-pane" role="tabpanel" aria-labelledby="history-tab" tabindex="0">
        <section class="cut-panel">
            <div class="cut-panel-heading">
                <div>
                    <h2>Historial de cortes pagados</h2>
                    <p>Los importes registrados aquí son inmutables y conservan la fecha exacta del pago.</p>
                </div>
                <button class="maintenance-primary-btn" type="button" data-bs-toggle="modal" data-bs-target="#maintenanceCutExportModal">
                    <i class="bi bi-file-earmark-arrow-down"></i> Exportar reporte
                </button>
            </div>

            <form class="cut-history-filters" method="GET" action="{{ route('maintenance-cuts.index') }}" aria-label="Filtros del historial de cortes">
                <input type="hidden" name="tab" value="historial">
                <label class="cut-filter-field">
                    <span>Propiedad</span>
                    <select class="form-select" name="history_property_id" data-control="select2" data-placeholder="Todas las propiedades" data-allow-clear="true">
                        <option value="">Todas las propiedades</option>
                        @foreach ($historyPropertyOptions as $property)
                            <option value="{{ $property->id }}" @selected($historyFilters['property_id'] === $property->id)>
                                {{ $property->internal_name }}{{ $property->internal_reference ? ' · '.$property->internal_reference : '' }}
                            </option>
                        @endforeach
                    </select>
                </label>
                <label class="cut-filter-field">
                    <span>Proveedor / técnico</span>
                    <select class="form-select" name="history_provider_id" data-control="select2" data-placeholder="Todos los proveedores / técnicos" data-allow-clear="true">
                        <option value="">Todos los proveedores / técnicos</option>
                        @foreach ($historyProviderOptions as $provider)
                            <option value="{{ $provider->id }}" @selected($historyFilters['provider_id'] === $provider->id)>
                                {{ $provider->name }}{{ $provider->is_active ? '' : ' · Inactivo' }}
                            </option>
                        @endforeach
                    </select>
                </label>
                <label class="cut-filter-field is-search">
                    <span>Buscar</span>
                    <div class="cut-search-box">
                        <i class="bi bi-search"></i>
                        <input class="form-control" type="search" name="history_search" value="{{ $historyFilters['search'] }}"
                            placeholder="Corte, ticket, propiedad o usuario..." autocomplete="off">
                    </div>
                </label>
                <label class="cut-filter-field">
                    <span>Pagado desde</span>
                    <input class="form-control" type="date" name="history_date_from" value="{{ $historyFilters['date_from'] }}">
                </label>
                <label class="cut-filter-field">
                    <span>Pagado hasta</span>
                    <input class="form-control" type="date" name="history_date_to" value="{{ $historyFilters['date_to'] }}">
                </label>
                <div class="cut-history-filter-actions">
                    <button class="maintenance-soft-btn" type="submit"><i class="bi bi-funnel"></i> Filtrar</button>
                    <a class="maintenance-plain-btn" href="{{ route('maintenance-cuts.index', ['tab' => 'historial']) }}">Limpiar</a>
                </div>
            </form>

            @forelse ($cuts as $cut)
                <details class="cut-history-item" @if ($loop->first && session('success')) open @endif>
                    <summary>
                        <span class="cut-history-reference">
                            <span class="cut-paid-icon"><i class="bi bi-check-lg"></i></span>
                            <span><strong>{{ $cut->display_reference }}</strong><small>{{ $cut->ticket_count }} tickets</small></span>
                        </span>
                        <span><small>Pagado</small><strong>{{ $cut->paid_at?->format('d/m/Y H:i') }}</strong></span>
                        <span><small>Proveedor / técnico</small><strong>{{ $cut->provider?->name ?? $cut->items->map(fn ($item) => $item->ticket?->currentProvider?->name)->filter()->first() ?? 'Sin técnico asignado' }}</strong></span>
                        <span><small>Registró</small><strong>{{ $cut->paidBy?->name ?? 'Usuario eliminado' }}</strong></span>
                        <span><small>Mano de obra</small><strong>${{ number_format((float) $cut->labor_total, 2) }}</strong></span>
                        <span><small>Materiales</small><strong>${{ number_format((float) $cut->material_total, 2) }}</strong></span>
                        <span class="cut-history-total"><small>Total pagado</small><strong>${{ number_format((float) $cut->grand_total, 2) }}</strong></span>
                        <i class="bi bi-chevron-down cut-history-chevron"></i>
                    </summary>
                    <div class="table-responsive cut-history-detail">
                        <table class="table align-middle mb-0">
                            <thead><tr><th>Ticket</th><th>Propiedad</th><th>Fecha de alta</th><th>Fecha de completado</th><th class="text-end">Mano de obra</th><th class="text-end">Materiales</th><th class="text-end">Total</th></tr></thead>
                            <tbody>
                                @foreach ($cut->items as $item)
                                    <tr>
                                        <td>
                                            @if ($item->ticket)
                                                <a href="{{ route('maintenance.show', $item->ticket) }}" class="cut-ticket-link">
                                                    <strong>#{{ $item->ticket->display_reference }}</strong><span>{{ $item->ticket->title }}</span>
                                                </a>
                                                @if ($item->ticket->childTickets->isNotEmpty())
                                                    <span class="maintenance-chip maintenance-chip-purple mt-1">
                                                        <i class="bi bi-collection me-1"></i> Master · {{ $item->ticket->childTickets->count() }} hijos
                                                    </span>
                                                @endif
                                            @else
                                                <span class="text-muted">Ticket no disponible</span>
                                            @endif
                                        </td>
                                        <td>{{ $item->ticket?->property?->internal_name ?? '-' }}</td>
                                        <td class="cut-ticket-date">
                                            <span>{{ $item->ticket?->created_at?->format('d/m/Y') ?: '-' }}</span>
                                            <small>{{ $item->ticket?->created_at?->format('H:i') ?: '' }}</small>
                                        </td>
                                        <td class="cut-ticket-date">
                                            <span>{{ $item->ticket?->completed_at?->format('d/m/Y') ?: '-' }}</span>
                                            <small>{{ $item->ticket?->completed_at?->format('H:i') ?: '' }}</small>
                                        </td>
                                        <td class="text-end text-nowrap">${{ number_format((float) $item->labor_total, 2) }}</td>
                                        <td class="text-end text-nowrap">${{ number_format((float) $item->material_total, 2) }}</td>
                                        <td class="text-end text-nowrap fw-bold">${{ number_format((float) $item->grand_total, 2) }}</td>
                                    </tr>
                                    @if ($item->ticket?->childTickets?->isNotEmpty())
                                        <tr class="cut-child-row">
                                            <td colspan="7">
                                                <details class="cut-child-details">
                                                    <summary>
                                                        <i class="bi bi-chevron-right"></i>
                                                        Ver tickets hijos agrupados
                                                    </summary>
                                                    <div class="cut-child-list">
                                                        @foreach ($item->ticket->childTickets as $childTicket)
                                                            <a class="cut-child-ticket" href="{{ route('maintenance.show', $childTicket) }}">
                                                                <strong>#{{ $childTicket->display_reference }}</strong>
                                                                <span>{{ $childTicket->title }}</span>
                                                                <small>{{ $childTicket->property?->internal_name ?? '-' }} · {{ $childTicket->completed_at?->format('d/m/Y H:i') ?: '-' }}</small>
                                                            </a>
                                                        @endforeach
                                                    </div>
                                                </details>
                                            </td>
                                        </tr>
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            @empty
                <div class="cut-empty is-compact">
                    <span><i class="bi bi-receipt"></i></span>
                    <h3>Aún no hay cortes pagados</h3>
                    <p>El primer pago aparecerá aquí con su detalle completo.</p>
                </div>
            @endforelse

            @if ($cuts->hasPages())
                <div class="p-3">{{ $cuts->appends(['tab' => 'historial'])->links() }}</div>
            @endif
        </section>
        </div>
        </div>
    </div>

    <div class="modal fade" id="maintenanceCutExportModal" tabindex="-1" aria-labelledby="maintenanceCutExportModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <form class="modal-content" method="GET" action="{{ route('maintenance-cuts.export.pdf') }}">
                <div class="modal-header">
                    <div>
                        <h3 class="modal-title mb-1" id="maintenanceCutExportModalLabel">Exportar reporte de cortes</h3>
                        <div class="text-muted fs-7">Filtra los pagos por proveedor o técnico, propiedad y período antes de descargar el reporte.</div>
                    </div>
                    <button type="button" class="btn btn-icon btn-sm btn-light" data-bs-dismiss="modal" aria-label="Cerrar">×</button>
                </div>
                <div class="modal-body">
                    @if ($errors->maintenanceCutExport->any())
                        <div class="alert alert-danger">{{ $errors->maintenanceCutExport->first() }}</div>
                    @endif
                    <div class="row g-4">
                        <div class="col-md-6">
                            <label class="form-label" for="maintenance-cut-report-providers">Proveedor(es) / técnico(s)</label>
                            <select id="maintenance-cut-report-providers" class="form-select" name="provider_ids[]" multiple
                                data-control="select2" data-placeholder="Todos los proveedores / técnicos" data-allow-clear="true">
                                @foreach ($historyProviderOptions as $provider)
                                    <option value="{{ $provider->id }}" @selected(in_array($provider->id, old('provider_ids', request()->input('provider_ids', []))))>
                                        {{ $provider->name }}{{ $provider->is_active ? '' : ' · Inactivo' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="maintenance-cut-report-properties">Propiedad(es)</label>
                            <select id="maintenance-cut-report-properties" class="form-select" name="property_ids[]" multiple
                                data-control="select2" data-placeholder="Todas las propiedades" data-allow-clear="true">
                                @foreach ($historyPropertyOptions as $property)
                                    <option value="{{ $property->id }}" @selected(in_array($property->id, old('property_ids', request()->input('property_ids', []))))>
                                        {{ $property->internal_name }}{{ $property->internal_reference ? ' · '.$property->internal_reference : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="maintenance-cut-report-date-from">Pagado desde</label>
                            <input id="maintenance-cut-report-date-from" class="form-control" type="date" name="date_from" value="{{ old('date_from', request()->input('date_from')) }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="maintenance-cut-report-date-to">Pagado hasta</label>
                            <input id="maintenance-cut-report-date-to" class="form-control" type="date" name="date_to" value="{{ old('date_to', request()->input('date_to')) }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="maintenance-cut-report-sort">Orden de pago</label>
                            <select id="maintenance-cut-report-sort" class="form-select" name="sort_paid">
                                <option value="paid_desc" @selected(old('sort_paid', request()->input('sort_paid', 'paid_desc')) === 'paid_desc')>Pagos más recientes</option>
                                <option value="paid_asc" @selected(old('sort_paid', request()->input('sort_paid')) === 'paid_asc')>Pagos más antiguos</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="maintenance-cut-report-search">Buscar corte o ticket</label>
                            <input id="maintenance-cut-report-search" class="form-control" type="search" name="search"
                                value="{{ old('search', request()->input('search')) }}" placeholder="Ej. CORTE-000011, folio o solicitud">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button class="btn btn-light-primary" type="submit" formmethod="GET" formaction="{{ route('maintenance-cuts.export.excel') }}">
                        <i class="bi bi-file-earmark-spreadsheet"></i> Descargar Excel
                    </button>
                    <button class="btn btn-primary" type="submit" formmethod="GET" formaction="{{ route('maintenance-cuts.export.pdf') }}">
                        <i class="bi bi-file-earmark-pdf"></i> Descargar PDF
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('styles')
<style>
    .table:not(.table-bordered) td:last-child, .table:not(.table-bordered) th:last-child, .table:not(.table-bordered) tr:last-child { padding-right: 10px !important; }
    .maintenance-cuts{display:grid;gap:1.25rem}.cut-heading{display:flex;align-items:flex-end;justify-content:space-between;gap:1rem}.cut-eyebrow{text-transform:uppercase;letter-spacing:.12em;color:#ff3366;font-size:.76rem;font-weight:800}.cut-title{margin:.2rem 0;font-size:clamp(1.7rem,3vw,2.35rem);font-weight:800;color:#101d3f}.cut-subtitle{margin:0;color:#77819a}.cut-metrics{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:1rem}.cut-metric{display:flex;align-items:center;gap:.8rem;background:#fff;border:1px solid #e8ebf2;border-radius:18px;padding:1rem;box-shadow:0 8px 24px rgba(20,36,72,.05)}.cut-metric>span:last-child{min-width:0}.cut-metric small,.cut-history-item small{display:block;color:#8490aa;font-size:.76rem}.cut-metric strong{display:block;color:#15213f;font-size:1.05rem;white-space:nowrap}.cut-metric-icon{width:42px;height:42px;display:grid;place-items:center;border-radius:13px;font-size:1.1rem}.cut-metric-icon.is-blue{color:#2878e5;background:#eaf3ff}.cut-metric-icon.is-purple{color:#7b4ee7;background:#f1edff}.cut-metric-icon.is-amber{color:#d98b00;background:#fff5db}.cut-metric-icon.is-green{color:#0aa862;background:#e5f9ef}.cut-panel{background:#fff;border:1px solid #e8ebf2;border-radius:20px;box-shadow:0 10px 32px rgba(20,36,72,.06);overflow:hidden}.cut-panel-heading{padding:1.25rem 1.4rem;display:flex;align-items:center;justify-content:space-between;gap:1rem;border-bottom:1px solid #edf0f5}.cut-panel-heading h2{font-size:1.12rem;font-weight:800;color:#15213f;margin:0}.cut-panel-heading p{color:#8490aa;margin:.25rem 0 0}.cut-select-all-button{border:0;background:#fff0f4;color:#e92158;border-radius:12px;padding:.65rem .9rem;font-weight:700;white-space:nowrap}.cut-table th{color:#77819a;font-size:.75rem;text-transform:uppercase;letter-spacing:.04em;border-bottom-color:#edf0f5;padding:.9rem .75rem}.cut-table td{padding:1rem .75rem;border-bottom-color:#f0f2f6;color:#303b57}.cut-check-column{width:46px;text-align:center}.cut-ticket-row{cursor:pointer;transition:.15s ease}.cut-ticket-row:hover,.cut-ticket-row.is-selected{background:#fff7f9}.cut-ticket-row.is-incompatible{background:#f8f9fc;cursor:not-allowed;opacity:.52}.cut-ticket-row.is-incompatible:hover{background:#f8f9fc}.cut-technician-name{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-weight:700;color:#303b57}.cut-ticket-link{display:flex;flex-direction:column;color:#15213f;text-decoration:none;min-width:170px}.cut-ticket-link strong{color:#ef285c}.cut-ticket-link span{font-size:.86rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:240px}.cut-payment-bar{position:sticky;bottom:1rem;z-index:3;margin:1rem;display:flex;align-items:center;gap:1rem;background:#17213b;color:#fff;border-radius:17px;padding:.85rem 1rem;box-shadow:0 15px 32px rgba(16,29,63,.2)}.cut-payment-count{min-width:105px;border-right:1px solid rgba(255,255,255,.16)}.cut-payment-count span{font-size:1.5rem;font-weight:800;display:block;line-height:1}.cut-payment-count small,.cut-payment-amounts small{color:#aeb9d1;display:block;font-size:.72rem}.cut-payment-amounts{display:flex;align-items:center;gap:1.5rem;flex:1}.cut-payment-amounts strong{display:block;font-size:.94rem}.cut-payment-amounts .is-total strong{font-size:1.2rem;color:#74e4ae}.cut-pay-button:disabled{opacity:.45;cursor:not-allowed}.cut-empty{text-align:center;padding:3rem 1rem}.cut-empty>span{display:grid;place-items:center;margin:0 auto .8rem;width:52px;height:52px;border-radius:16px;background:#e9f9f0;color:#0aa862;font-size:1.35rem}.cut-empty h3{font-size:1.05rem;margin:0;color:#15213f}.cut-empty p{color:#8490aa;margin:.3rem 0 0}.cut-empty.is-compact{padding:2rem}.cut-history-item{border-bottom:1px solid #edf0f5}.cut-history-item summary{list-style:none;cursor:pointer;display:grid;grid-template-columns:1.15fr repeat(4,1fr) 1.1fr auto;align-items:center;gap:1rem;padding:1rem 1.35rem}.cut-history-item summary::-webkit-details-marker{display:none}.cut-history-item summary>span>strong{display:block;color:#24304d;font-size:.88rem}.cut-history-reference{display:flex;align-items:center;gap:.65rem}.cut-paid-icon{display:grid;width:34px;height:34px;place-items:center;border-radius:11px;background:#e5f9ef;color:#0aa862}.cut-history-reference small{margin-top:.1rem}.cut-history-total strong{color:#0a9a5a!important;font-size:1rem!important}.cut-history-chevron{color:#8490aa;transition:transform .2s}.cut-history-item[open] .cut-history-chevron{transform:rotate(180deg)}.cut-history-detail{background:#f8f9fc;border-top:1px solid #edf0f5;padding:.35rem 1.1rem}.cut-history-detail table{background:#fff}.cut-history-detail th{font-size:.75rem;color:#8490aa}.form-check-input:checked{background-color:#ff3366;border-color:#ff3366}
    @media(max-width:1100px){.cut-metrics{grid-template-columns:repeat(2,minmax(0,1fr))}.cut-history-item summary{grid-template-columns:1.3fr repeat(2,1fr) 1.1fr auto}.cut-history-item summary>span:nth-of-type(3),.cut-history-item summary>span:nth-of-type(4){display:none}}
    @media(max-width:767px){.maintenance-cuts{padding-top:1rem!important;padding-bottom:6rem!important}.cut-heading{align-items:flex-start;flex-direction:column}.cut-heading .maintenance-plain-btn{width:100%;justify-content:center}.cut-metrics{grid-template-columns:1fr 1fr;gap:.6rem}.cut-metric{padding:.75rem;border-radius:14px}.cut-metric-icon{display:none}.cut-metric strong{font-size:.92rem}.cut-panel{border-radius:16px}.cut-panel-heading{align-items:flex-start;padding:1rem;flex-direction:column}.cut-select-all-button{width:100%}.cut-table-wrap{max-height:58vh}.cut-table th,.cut-table td{padding:.75rem .6rem}.cut-payment-bar{bottom:82px;margin:.65rem;display:grid;grid-template-columns:auto 1fr;padding:.75rem}.cut-payment-count{min-width:80px}.cut-payment-amounts{justify-content:flex-end;gap:.7rem}.cut-payment-amounts>span:not(.is-total){display:none}.cut-pay-button{grid-column:1/-1;width:100%;justify-content:center}.cut-history-item summary{grid-template-columns:1fr 1fr auto;gap:.55rem;padding:.9rem 1rem}.cut-history-item summary>span:nth-of-type(3),.cut-history-item summary>span:nth-of-type(4),.cut-history-item summary>span:nth-of-type(5){display:none}.cut-history-total{text-align:right}.cut-history-detail{padding:.2rem}.cut-subtitle{font-size:.9rem}}
    .cut-tabs{display:flex;align-items:center;gap:.45rem;padding:.35rem;background:#eef1f6;border-radius:15px;width:max-content;max-width:100%}.cut-tab{display:flex;align-items:center;gap:.5rem;border:0;background:transparent;color:#6e7892;border-radius:11px;padding:.7rem 1rem;font-weight:700;transition:.18s ease}.cut-tab span{display:grid;place-items:center;min-width:23px;height:23px;padding:0 .35rem;border-radius:999px;background:#dfe4ed;color:#68738d;font-size:.72rem}.cut-tab:hover{color:#17213b}.cut-tab.active{background:#fff;color:#ef285c;box-shadow:0 4px 14px rgba(25,40,75,.09)}.cut-tab.active span{background:#fff0f4;color:#ef285c}.cut-workspace{display:grid;grid-template-columns:minmax(0,1fr) 320px;align-items:start;background:#f7f8fb}.cut-table-column{min-width:0;background:#fff;border-right:1px solid #edf0f5}.cut-table{min-width:980px}.cut-table th:last-child,.cut-table td:last-child{padding-right:1.5rem}.cut-summary-card{position:sticky;top:1rem;margin:1.2rem;background:#17213b;color:#fff;border-radius:18px;padding:1.2rem;box-shadow:0 16px 35px rgba(16,29,63,.17)}.cut-summary-heading{display:flex;align-items:center;gap:.75rem;padding-bottom:1rem;border-bottom:1px solid rgba(255,255,255,.12)}.cut-summary-heading small{color:#9eaac3;display:block;font-size:.72rem}.cut-summary-heading h3{font-size:1rem;margin:.12rem 0 0;color:#fff;font-weight:800}.cut-summary-icon{width:40px;height:40px;display:grid;place-items:center;border-radius:12px;background:rgba(255,51,102,.16);color:#ff5b83}.cut-summary-count{display:flex;align-items:center;justify-content:space-between;margin:1rem 0;padding:.8rem .9rem;border-radius:12px;background:rgba(255,255,255,.07);color:#c4cce0;font-size:.82rem}.cut-summary-count strong{color:#fff;font-size:1.2rem;margin-right:.25rem}.cut-summary-count i{color:#ff5b83;font-size:1.05rem}.cut-summary-lines{display:grid;gap:.75rem}.cut-summary-lines>div{display:flex;align-items:center;justify-content:space-between;gap:1rem;color:#aeb9d1;font-size:.84rem}.cut-summary-lines strong{color:#fff;font-size:.94rem}.cut-summary-lines .cut-summary-total{margin-top:.15rem;padding-top:1rem;border-top:1px solid rgba(255,255,255,.14);color:#fff}.cut-summary-total span{font-weight:700}.cut-summary-total strong{color:#74e4ae;font-size:1.45rem}.cut-summary-note{display:flex;gap:.45rem;margin:1rem 0;color:#96a3bd;font-size:.73rem;line-height:1.4}.cut-summary-card .cut-pay-button{width:100%;justify-content:center;padding:.78rem 1rem}.tab-pane>.cut-panel{margin-top:0}
    .cut-filters{--cut-filter-height:43px;display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.15fr) minmax(0,1.4fr);align-items:end;gap:.85rem;padding:1rem;background:#fbfcfe;border-bottom:1px solid #edf0f5}.cut-filter-field{display:grid;gap:.35rem;margin:0}.cut-filter-field span{color:#69758e;font-size:.74rem;font-weight:800;text-transform:uppercase;letter-spacing:.04em}.cut-filter-field .form-select,.cut-filter-field .form-control{height:var(--cut-filter-height);min-height:var(--cut-filter-height);border-color:#dfe4ed;color:#24304d;font-weight:600}.cut-filter-field .select2-container{width:100%!important}.cut-filter-field .select2-selection--single{height:var(--cut-filter-height);min-height:var(--cut-filter-height);border-color:#dfe4ed}.cut-filter-field .select2-selection__rendered{font-weight:600;color:#24304d;line-height:calc(var(--cut-filter-height) - 2px);padding-left:1rem;padding-right:2.2rem}.cut-filter-field .select2-selection__arrow{height:calc(var(--cut-filter-height) - 2px);right:.65rem}.cut-search-box{position:relative}.cut-search-box i{position:absolute;left:.9rem;top:50%;transform:translateY(-50%);color:#8a95ad;pointer-events:none}.cut-search-box .form-control{padding-left:2.35rem}.cut-filter-count{align-self:center;display:inline-flex;justify-content:center;min-width:92px;border-radius:999px;background:#fff0f4;color:#ef285c;padding:.55rem .8rem;font-weight:800;font-size:.78rem;white-space:nowrap}.cut-filter-empty td{background:#fff!important;color:#8490aa}.cut-filter-empty span{display:grid;place-items:center;margin:0 auto .65rem;width:42px;height:42px;border-radius:14px;background:#eef3fb;color:#69758e;font-size:1.05rem}.cut-filter-empty strong{display:block;color:#24304d}.cut-filter-empty small{display:block;margin-top:.2rem;color:#8490aa}
    @media(max-width:1200px){.cut-workspace{grid-template-columns:1fr}.cut-table-column{border-right:0;border-bottom:1px solid #edf0f5}.cut-summary-card{position:static;margin:1rem;display:grid;grid-template-columns:1fr 1.5fr;column-gap:1rem}.cut-summary-heading{grid-column:1/-1}.cut-summary-count{margin-bottom:0}.cut-summary-lines{grid-row:2/4;grid-column:2}.cut-summary-note{margin:.8rem 0 0}.cut-summary-card .cut-pay-button{align-self:end}}
    @media(max-width:767px){.cut-tabs{width:100%;display:grid;grid-template-columns:1fr}.cut-tab{justify-content:center;padding:.7rem .5rem;font-size:.82rem}.cut-tab i{display:none}.cut-tab span{min-width:20px;height:20px}.cut-workspace{display:block}.cut-table-wrap{max-height:none}.cut-summary-card{display:block;margin:.75rem;border-radius:15px;padding:1rem}.cut-summary-count{margin:1rem 0}.cut-summary-lines{display:grid}.cut-summary-note{margin:1rem 0}.cut-table th:last-child,.cut-table td:last-child{padding-right:1rem}}
    .cut-workspace{gap:1.25rem;padding:1.25rem}.cut-table-column{border:1px solid #e7ebf2;border-radius:16px;overflow:hidden}.cut-table th:last-child,.cut-table td:last-child{padding-right:2rem}.cut-summary-card{margin:0;background:#fff;color:#17213b;border:1px solid #e2e7f0;box-shadow:0 12px 28px rgba(25,40,75,.09)}.cut-summary-heading{border-bottom-color:#e8ecf3}.cut-summary-heading small{color:#8792aa}.cut-summary-heading h3{color:#17213b}.cut-summary-icon{background:#fff0f4;color:#ef285c}.cut-summary-count{background:#f6f7fa;color:#69758e;border:1px solid #ebedf3}.cut-summary-count strong{color:#17213b}.cut-summary-lines>div{color:#69758e}.cut-summary-lines strong{color:#17213b}.cut-summary-lines .cut-summary-total{border-top-color:#e5e9f0;color:#17213b}.cut-summary-note{color:#7d889f}.cut-summary-note i{color:#ef285c}
    @media(max-width:1200px){.cut-summary-card{margin:0}}
    @media(max-width:767px){.cut-workspace{padding:.75rem;display:grid;gap:.75rem}.cut-summary-card{margin:0}.cut-table th:last-child,.cut-table td:last-child{padding-right:1.35rem}}
    .cut-filters .cut-filter-field{grid-template-columns:minmax(0,1fr)}
    .cut-filters .select2-selection__rendered{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .cut-selection{grid-column:1/-1;display:flex;align-items:center;flex-wrap:wrap;gap:.4rem .85rem;color:#303b57;font-weight:700;font-size:.86rem}
    .cut-clear-all{border:0;background:transparent;color:#c31d4c;font-weight:700;padding:.5rem 0;margin-left:auto}
    .cut-clear-all:enabled:hover{text-decoration:underline}
    .cut-clear-all:disabled,.cut-select-all-button:disabled{color:#77819a;cursor:not-allowed}
    @media(max-width:767px){.cut-filters{grid-template-columns:minmax(0,1fr);padding:.85rem}}
    .cut-history-filters{display:grid;grid-template-columns:minmax(170px,1fr) minmax(190px,1fr) minmax(220px,1.2fr) minmax(145px,.7fr) minmax(145px,.7fr) auto;align-items:end;gap:.85rem;padding:1rem;background:#fbfcfe;border-bottom:1px solid #edf0f5}.cut-history-filter-actions{display:flex;align-items:center;gap:.5rem;height:43px}.cut-history-filter-actions .maintenance-soft-btn,.cut-history-filter-actions .maintenance-plain-btn{height:43px;white-space:nowrap}.cut-history-item summary{grid-template-columns:1.15fr repeat(5,1fr) 1.1fr auto}
    @media(max-width:1300px){.cut-history-filters{grid-template-columns:repeat(3,minmax(0,1fr))}.cut-history-filter-actions{height:auto}.cut-history-item summary{grid-template-columns:1.3fr repeat(3,1fr) 1.1fr auto}.cut-history-item summary>span:nth-of-type(3),.cut-history-item summary>span:nth-of-type(5){display:none}}
    @media(max-width:767px){.cut-panel-heading .maintenance-primary-btn{width:100%;justify-content:center}.cut-history-filters{grid-template-columns:1fr;padding:.85rem}.cut-history-filter-actions{height:43px}.cut-history-filter-actions>*{flex:1;justify-content:center}.cut-history-item summary>span:nth-of-type(3),.cut-history-item summary>span:nth-of-type(4),.cut-history-item summary>span:nth-of-type(5),.cut-history-item summary>span:nth-of-type(6){display:none}}
    @media(min-width:768px){.cut-table-wrap{overflow-x:visible}.cut-table{width:100%;min-width:0;table-layout:fixed}.cut-ticket-link{min-width:0}.cut-table th,.cut-table td{padding-left:.5rem;padding-right:.5rem}.cut-table th:nth-child(2){width:14%}.cut-table th:nth-child(3){width:15%}.cut-table th:nth-child(4){width:12%}.cut-table th:nth-child(5),.cut-table th:nth-child(6){width:12%}.cut-table th:nth-child(7),.cut-table th:nth-child(8){width:9%}.cut-table th:nth-child(9){width:10%}.cut-table th:last-child,.cut-table td:last-child{padding-right:1.75rem}}
    @media(max-width:767px){.cut-table{min-width:1020px}.cut-table-wrap{overflow-x:auto}}
    .cut-zero-cost-table{padding:0 1.25rem 1.25rem}.cut-zero-cost-table .cut-table{border:1px solid #e7ebf2;border-radius:16px;overflow:hidden}
    @media(max-width:767px){.cut-zero-cost-table{padding:.75rem}.cut-zero-cost-table .cut-table{min-width:920px}}
    .cut-child-row td{background:#fbfcfe!important;padding:.75rem 1rem 1rem!important}.cut-child-details{border:1px dashed #d8deea;border-radius:12px;background:#fff}.cut-child-details summary{display:flex;align-items:center;gap:.45rem;padding:.75rem .9rem;cursor:pointer;color:#5f6b84;font-weight:800}.cut-child-details summary::-webkit-details-marker{display:none}.cut-child-details[open] summary i{transform:rotate(90deg)}.cut-child-details summary i{transition:.16s ease}.cut-child-list{display:grid;gap:.5rem;padding:0 .9rem .9rem}.cut-child-ticket{display:grid;grid-template-columns:auto minmax(0,1fr) minmax(150px,auto);gap:.75rem;align-items:center;color:#24304d;text-decoration:none;padding:.55rem .65rem;border-radius:10px;background:#f7f8fb}.cut-child-ticket strong{color:#ef285c}.cut-child-ticket span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.cut-child-ticket small{color:#8490aa;text-align:right}
    @media(max-width:767px){.cut-child-ticket{grid-template-columns:1fr;gap:.15rem}.cut-child-ticket small{text-align:left}}
    .cut-ticket-date{min-width:118px;white-space:normal!important;line-height:1.2}.cut-ticket-date span{display:block;white-space:nowrap;font-weight:700;color:#303b57}.cut-ticket-date small{display:block;margin-top:.18rem;white-space:nowrap;color:#8490aa;font-size:.76rem}.cut-table-wrap{overflow-x:auto!important}@media(min-width:768px){.cut-table{min-width:1100px!important}.cut-table th:nth-child(5),.cut-table th:nth-child(6){width:118px!important}}
</style>
@endpush

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const currency = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });

    function normalize(value) {
        return String(value || '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase()
            .trim();
    }

    document.querySelectorAll('[data-cut-form]').forEach(form => {
        const boxes = Array.from(form.querySelectorAll('.cut-ticket-checkbox'));
        const rows = boxes.map(box => ({ box, row: box.closest('.cut-ticket-row') })).filter(item => item.row);
        const selectAll = document.querySelector(`[data-cut-select-all="${form.id}"]`);
        const clearAll = form.querySelector('[data-cut-clear-all]');
        const selectionLabel = form.querySelector('[data-cut-selection-label]');
        const payButton = form.querySelector('[data-cut-submit]');
        const propertyFilter = form.querySelector('[data-cut-property-filter]');
        const technicianFilter = form.querySelector('[data-cut-technician-filter]');
        const searchInput = form.querySelector('[data-cut-search]');
        const filterCount = form.querySelector('[data-cut-filter-count]');
        const emptyRow = form.querySelector('[data-cut-filter-empty]');
        const selectedCount = form.querySelector('[data-cut-selected-count]');
        const selectedTechnician = form.querySelector('[data-cut-selected-technician]');
        const selectedLabor = form.querySelector('[data-cut-selected-labor]');
        const selectedMaterials = form.querySelector('[data-cut-selected-materials]');
        const selectedGrand = form.querySelector('[data-cut-selected-grand]');

        function selectedBoxes() {
            return boxes.filter(box => box.checked);
        }

        function compatibleVisibleBoxes() {
            const visible = rows.filter(({ row, box }) => !row.classList.contains('d-none') && !box.disabled)
                .map(({ box }) => box);
            const technicianKey = visible[0]?.dataset.technicianKey;
            return visible.filter(box => box.dataset.technicianKey === technicianKey);
        }

        function updateSummary() {
            const selected = selectedBoxes();
            const technicianKey = selected[0]?.dataset.technicianKey || null;
            const technicianName = selected[0]?.dataset.technicianName || 'Sin seleccionar';
            const sum = key => selected.reduce((total, box) => total + Number(box.dataset[key] || 0), 0);

            if (selectedCount) selectedCount.textContent = selected.length;
            selectionLabel.textContent = `${selected.length} ${selected.length === 1 ? 'seleccionado' : 'seleccionados'}`;
            clearAll.disabled = selected.length === 0;
            if (selectedTechnician) selectedTechnician.textContent = technicianName;
            if (selectedLabor) selectedLabor.textContent = currency.format(sum('labor'));
            if (selectedMaterials) selectedMaterials.textContent = currency.format(sum('materials'));
            if (selectedGrand) selectedGrand.textContent = currency.format(sum('grand'));
            if (payButton) payButton.disabled = selected.length === 0;

            rows.forEach(({ box, row }) => {
                const incompatible = Boolean(technicianKey && box.dataset.technicianKey !== technicianKey);
                box.disabled = incompatible;
                row.classList.toggle('is-selected', box.checked);
                row.classList.toggle('is-incompatible', incompatible);
                row.setAttribute('title', incompatible ? 'Solo puedes incluir tickets del mismo técnico en este corte.' : '');
            });

            if (selectAll) {
                const compatible = compatibleVisibleBoxes();
                selectAll.disabled = compatible.length === 0;
                selectAll.innerHTML = compatible.length && compatible.every(box => box.checked)
                    ? '<i class="bi bi-square"></i> Desmarcar visibles'
                    : '<i class="bi bi-check2-square"></i> Seleccionar visibles';
            }
        }

        function applyFilters() {
            const propertyId = propertyFilter?.value || 'all';
            const technicianKey = technicianFilter?.value || 'all';
            const query = normalize(searchInput?.value || '');
            let visibleCount = 0;

            rows.forEach(({ row }) => {
                const matchesProperty = propertyId === 'all' || row.dataset.propertyId === propertyId;
                const matchesTechnician = technicianKey === 'all' || row.dataset.technicianKey === technicianKey;
                const searchable = normalize(row.dataset.search || row.textContent);
                const matchesSearch = !query || searchable.includes(query);
                const visible = matchesProperty && matchesTechnician && matchesSearch;

                row.classList.toggle('d-none', !visible);
                if (visible) visibleCount += 1;
            });

            emptyRow?.classList.toggle('d-none', visibleCount > 0);
            if (filterCount) {
                filterCount.textContent = `${visibleCount} ${visibleCount === 1 ? 'ticket visible' : 'tickets visibles'}`;
            }
            updateSummary();
        }

        boxes.forEach(box => {
            box.addEventListener('change', updateSummary);
            box.closest('tr')?.addEventListener('click', event => {
                if (box.disabled || event.target.closest('a, input, button')) return;
                box.checked = !box.checked;
                updateSummary();
            });
        });

        selectAll?.addEventListener('click', () => {
            const compatible = compatibleVisibleBoxes();
            const shouldSelect = compatible.some(box => !box.checked);
            compatible.forEach(box => box.checked = shouldSelect);
            updateSummary();
        });

        clearAll.addEventListener('click', () => {
            selectedBoxes().forEach(box => box.checked = false);
            updateSummary();
        });

        [propertyFilter, technicianFilter].forEach(filter => {
            filter?.addEventListener('change', applyFilters);
            if (filter && window.jQuery) {
                window.jQuery(filter).on('change.maintenanceCutFilters', applyFilters);
            }
        });
        searchInput?.addEventListener('input', applyFilters);

        form.addEventListener('submit', event => {
            const count = selectedBoxes().length;
            const confirmTemplate = form.dataset.cutConfirm || '¿Confirmas el cierre de :count ticket(s)?';
            const confirmMessage = confirmTemplate.replace(':count', count);
            if (!count || !window.confirm(confirmMessage)) {
                event.preventDefault();
            } else if (payButton) {
                payButton.disabled = true;
                payButton.innerHTML = `<span class="spinner-border spinner-border-sm"></span> ${form.dataset.cutSubmittingLabel || 'Registrando corte...'}`;
            }
        });

        applyFilters();
    });
});
</script>
@endpush
