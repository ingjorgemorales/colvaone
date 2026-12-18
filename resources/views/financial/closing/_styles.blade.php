<style>
    .closing-page { width: 100%; min-width: 0; max-width: 1680px; margin: 0 auto; color: #1e293b; }
    [x-cloak] { display: none !important; }

    /* Sub-navegación */
    .closing-nav { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 20px; }
    .closing-tabs, .closing-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    /* Pestañas: blancas con texto azul (visibles sobre el fondo); la activa en azul oscuro. */
    .closing-tab {
        display: inline-flex; align-items: center; gap: 8px; padding: 6px 18px 6px 6px; border-radius: 9999px; min-height: 42px;
        font-size: 13.5px; font-weight: 600; text-decoration: none; color: #1e4f85; background: #fff;
        border: 1px solid rgba(18,63,110,.18); box-shadow: 0 1px 2px rgba(15,23,42,.06), 0 1px 3px rgba(18,63,110,.06);
        transition: background-color .2s ease, color .2s ease, border-color .2s ease, box-shadow .2s ease, transform .2s ease;
    }
    .closing-tab > svg, .closing-tab > i {
        flex-shrink: 0; width: 28px; height: 28px; padding: 6px; border-radius: 9999px; box-sizing: border-box;
        background: rgba(18,63,110,.08); color: #123f6e; transition: background-color .2s ease, color .2s ease;
    }
    .closing-tab:hover {
        color: #123f6e; background: #eef4fb; border-color: rgba(18,63,110,.45);
        box-shadow: 0 4px 12px rgba(18,63,110,.14); transform: translateY(-1px);
    }
    .closing-tab:hover > svg, .closing-tab:hover > i { background: #123f6e; color: #fff; }
    .closing-tab:focus-visible { outline: 3px solid rgba(37,99,235,.35); outline-offset: 2px; }
    .closing-tab.active {
        background: linear-gradient(135deg, #1a4d82 0%, #123f6e 55%, #0d2e52 100%); color: #fff; border-color: #123f6e;
        box-shadow: 0 4px 14px rgba(18,63,110,.28);
    }
    .closing-tab.active > svg, .closing-tab.active > i { background: rgba(255,255,255,.16); color: #fff; }
    .closing-tab.active:hover { color: #fff; transform: translateY(-1px); box-shadow: 0 6px 18px rgba(18,63,110,.34); }
    @media (prefers-reduced-motion: reduce) { .closing-tab, .closing-tab:hover { transition: none; transform: none; } }

    /* Botones */
    .btn-pill-primary, .btn-pill-secondary, .btn-pill-danger {
        display: inline-flex; align-items: center; justify-content: center; gap: 8px; border-radius: 9999px; min-height: 42px; padding: 10px 20px;
        font-size: 13.5px; font-weight: 600; text-decoration: none; cursor: pointer; transition: all .2s ease; white-space: nowrap; line-height: 1.2;
    }
    .btn-pill-primary { background: #123f6e; color: #fff; border: 1px solid #123f6e; box-shadow: 0 3px 10px rgba(18,63,110,.18); }
    .btn-pill-primary:hover { background: #0d2e52; color: #fff; transform: translateY(-1px); }
    .btn-pill-primary:disabled { opacity: .6; cursor: wait; transform: none; }
    .btn-pill-secondary { background: #fff; color: #123f6e; border: 1px solid rgba(18,63,110,.2); }
    .btn-pill-secondary:hover { background: rgba(18,63,110,.05); border-color: #123f6e; }
    .btn-pill-danger { background: #fff; color: #dc2626; border: 1px solid rgba(220,38,38,.3); }
    .btn-pill-danger:hover { background: rgba(220,38,38,.05); }
    .btn-pill-sm { min-height: 34px; padding: 6px 14px; font-size: 12.5px; }
    .btn-pill-primary svg, .btn-pill-secondary svg, .btn-pill-danger svg,
    .btn-pill-primary i, .btn-pill-secondary i, .btn-pill-danger i { width: 15px; height: 15px; }
    .action-btn {
        display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; border-radius: 8px; padding: 0;
        background: rgba(18,63,110,.05); color: #123f6e; text-decoration: none; border: 1px solid rgba(18,63,110,.08); cursor: pointer; transition: all .15s ease;
    }
    .action-btn:hover { background: #123f6e; color: #fff; border-color: #123f6e; }
    .action-btn.danger { color: #dc2626; background: rgba(220,38,38,.05); border-color: rgba(220,38,38,.12); }
    .action-btn.danger:hover { background: #dc2626; color: #fff; }
    .action-btn svg, .action-btn i { width: 15px; height: 15px; }

    /* Filtros */
    .closing-filters { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 16px; }
    .filter-pill {
        display: inline-flex; align-items: center; gap: 8px; background: #e2e8f0; border: 1px solid #cbd5e1;
        border-radius: 9999px; min-height: 42px; padding: 0 14px; transition: all .2s ease; max-width: 100%;
    }
    .filter-pill:focus-within { background: #fff; border-color: #123f6e; box-shadow: 0 0 0 3px rgba(18,63,110,.12); }
    .filter-pill label { font-size: 12.5px; font-weight: 600; color: #475569; white-space: nowrap; margin: 0; }
    .filter-pill input, .filter-pill select { background: transparent; border: none; outline: none; font-size: 13px; color: #1e293b; padding: 8px 0; min-width: 0; }
    .filter-pill select { font-weight: 600; color: #123f6e; cursor: pointer; max-width: 210px; }
    .filter-pill svg, .filter-pill i { width: 15px; height: 15px; color: #64748b; flex-shrink: 0; }
    .filter-pill.search { flex: 1 1 220px; max-width: 340px; }
    .filter-pill.search input { width: 100%; }
    .filter-check { display: inline-flex; align-items: center; gap: 7px; font-size: 12.5px; font-weight: 600; color: #475569; cursor: pointer; }
    .filter-check input { width: 16px; height: 16px; accent-color: #123f6e; }

    /* Tarjetas */
    .closing-card { background: #fff; border-radius: 16px; border: 1px solid rgba(18,63,110,.1); box-shadow: 0 4px 20px rgba(18,63,110,.05); overflow: hidden; margin-bottom: 22px; min-width: 0; }
    .closing-card-header { padding: 16px 22px; border-bottom: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
    .closing-card-header h3 { margin: 0; font-size: 16px; font-weight: 700; color: #123f6e; }
    .closing-card-header p { margin: 3px 0 0; font-size: 12.5px; color: #64748b; }
    .closing-card-body { padding: 20px 22px; }
    @media (max-width: 640px) { .closing-card-body { padding: 16px; } .closing-card-header { padding: 14px 16px; } }

    /* Indicadores */
    .closing-kpis { display: grid; grid-template-columns: repeat(8, minmax(0, 1fr)); gap: 10px; margin-bottom: 18px; }
    @media (max-width: 1280px) { .closing-kpis { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
    @media (max-width: 560px) { .closing-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    .closing-kpi { background: #fff; border: 1px solid rgba(18,63,110,.1); border-left-width: 4px; border-radius: 12px; padding: 11px 14px; text-decoration: none; display: block; transition: all .15s ease; }
    a.closing-kpi:hover { transform: translateY(-1px); box-shadow: 0 4px 14px rgba(18,63,110,.08); }
    .closing-kpi.active { box-shadow: 0 0 0 2px #123f6e; }
    .closing-kpi .kpi-label { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: #64748b; }
    .closing-kpi .kpi-value { font-size: 22px; font-weight: 800; margin-top: 2px; font-variant-numeric: tabular-nums; color: #1e293b; }

    /* Estados / chips */
    .status-badge { display: inline-flex; align-items: center; gap: 5px; padding: 3px 10px; border-radius: 9999px; font-size: 11.5px; font-weight: 700; white-space: nowrap; border: 1px solid transparent; }
    .badge-ok { background: #dcfce7; color: #166534; border-color: #86efac; }
    .badge-error { background: #fee2e2; color: #991b1b; border-color: #fca5a5; }
    .badge-warn { background: #fef3c7; color: #92400e; border-color: #fcd34d; }
    .badge-info { background: #eff6ff; color: #1e3a8a; border-color: #bfdbfe; }
    .badge-muted { background: #f1f5f9; color: #64748b; border-color: #e2e8f0; }
    .chip { display: inline-flex; align-items: center; gap: 4px; padding: 2px 9px; border-radius: 9999px; font-size: 11.5px; font-weight: 600; background: rgba(18,63,110,.07); color: #123f6e; margin: 1px 2px 1px 0; }
    .chip.warn { background: #fef3c7; color: #92400e; }
    .muted { color: #94a3b8; }
    .dot { display: inline-block; width: 9px; height: 9px; border-radius: 50%; flex-shrink: 0; }

    /* Tablas simples */
    .closing-table-wrap { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }
    .closing-table { width: 100%; border-collapse: collapse; font-size: 13px; text-align: left; }
    .closing-table thead th { background: #f8fafc; color: #334155; font-weight: 700; font-size: 11.5px; padding: 11px 14px; border-bottom: 2px solid #e2e8f0; white-space: nowrap; text-transform: uppercase; letter-spacing: .03em; }
    .closing-table tbody td { padding: 10px 14px; border-bottom: 1px solid #eef2f7; vertical-align: middle; color: #334155; }
    .closing-table tbody tr:hover td { background: rgba(18,63,110,.02); }
    .closing-table tr.is-inactive td { opacity: .55; }
    .closing-empty { padding: 48px 24px; text-align: center; color: #64748b; }
    .closing-empty .icon { width: 52px; height: 52px; border-radius: 50%; background: #f1f5f9; display: grid; place-items: center; margin: 0 auto 12px; color: #94a3b8; }
    .closing-empty strong { display: block; font-size: 15px; color: #1e293b; margin-bottom: 6px; }

    /* Formularios */
    .form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px 20px; }
    .form-grid .full { grid-column: 1 / -1; }
    @media (max-width: 760px) { .form-grid { grid-template-columns: minmax(0, 1fr); } }
    .form-label { display: block; font-size: 12.5px; font-weight: 700; color: #334155; margin-bottom: 6px; }
    .form-label .req { color: #dc2626; }
    .form-input, .form-select, .form-textarea {
        width: 100%; border: 1px solid #cbd5e1; border-radius: 10px; padding: 10px 12px; font-size: 13.5px; color: #1e293b; background: #fff; outline: none;
        transition: border-color .15s ease, box-shadow .15s ease;
    }
    .form-input:focus, .form-select:focus, .form-textarea:focus { border-color: #123f6e; box-shadow: 0 0 0 3px rgba(18,63,110,.12); }
    .form-input:disabled, .form-select:disabled, .form-textarea:disabled { background: #f1f5f9; color: #94a3b8; }
    .form-help { font-size: 12px; color: #64748b; margin-top: 5px; }
    .form-error { font-size: 12px; color: #dc2626; margin-top: 5px; font-weight: 600; }
    .form-check { display: inline-flex; align-items: center; gap: 8px; font-size: 13px; color: #334155; cursor: pointer; }
    .form-check input { width: 16px; height: 16px; accent-color: #123f6e; }
    .alert-box { margin-bottom: 16px; padding: 13px 16px; border-radius: 10px; font-size: 13.5px; display: flex; gap: 10px; align-items: flex-start; }
    .alert-box svg, .alert-box i { width: 18px; height: 18px; flex-shrink: 0; margin-top: 1px; }
    .alert-success { color: #065f46; background: rgba(5,150,105,.1); border: 1px solid rgba(5,150,105,.25); }
    .alert-error { color: #991b1b; background: rgba(220,38,38,.08); border: 1px solid rgba(220,38,38,.25); }
    .alert-warning { color: #92400e; background: #fffbeb; border: 1px solid #fde68a; }
    .alert-info { color: #1e3a8a; background: #eff6ff; border: 1px solid #bfdbfe; }

    /* Indicadores visuales de vencimiento (tabla y leyenda) */
    /* Colores de los indicadores: salen de Ajustes > Estados (estados y condiciones calculadas). */
    {!! \App\Models\ClosingStatus::indicatorCss() !!}

    /* Modal */
    .closing-modal-backdrop { position: fixed; inset: 0; background: rgba(15,23,42,.45); z-index: 80; display: flex; align-items: center; justify-content: center; padding: 16px; }
    .closing-modal { background: #fff; border-radius: 16px; width: 100%; max-width: 460px; max-height: calc(100vh - 32px); overflow-y: auto; box-shadow: 0 20px 50px rgba(15,23,42,.3); }
    .closing-modal-header { padding: 16px 20px; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; gap: 12px; align-items: flex-start; }
    .closing-modal-header h4 { margin: 0; font-size: 15px; font-weight: 700; color: #123f6e; }
    .closing-modal-header p { margin: 3px 0 0; font-size: 12px; color: #64748b; }
    .closing-modal-body { padding: 16px 20px; display: grid; gap: 14px; }
    .closing-modal-footer { padding: 14px 20px; border-top: 1px solid #e2e8f0; display: flex; justify-content: flex-end; gap: 8px; flex-wrap: wrap; background: #fafbfc; }

    /* Aviso flotante */
    .closing-toast { position: fixed; right: 20px; bottom: 20px; z-index: 90; max-width: 380px; padding: 12px 16px; border-radius: 12px; font-size: 13px; font-weight: 600; box-shadow: 0 10px 30px rgba(15,23,42,.2); }
</style>
