<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Inicio') - Sistema de Control CPUS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        body {
            background-color: #f8fafc;
            font-family: 'Inter', 'Segoe UI', -apple-system, BlinkMacSystemFont, Roboto, Helvetica, Arial, sans-serif;
            min-height: 100vh;
            margin: 0;
        }

        /* =========================================================
           APP SHELL & SIDEBAR VERTICAL AUTO-EXPANDIBLE RESPONSIVE
           ========================================================= */
        .app-shell {
            display: flex;
            min-height: 100vh;
        }
        .sidebar-vertical,
        .sidebar-vertical.offcanvas-lg {
            --bs-offcanvas-bg: #0f172a;
            --bs-offcanvas-color: #f8fafc;
            width: 255px;
            background-color: #0f172a !important;
            color: #f8fafc !important;
            flex-shrink: 0;
            transition: width 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        }
        @media (min-width: 992px) {
            .sidebar-vertical,
            .sidebar-vertical.offcanvas-lg {
                position: sticky;
                top: 0;
                height: 100vh;
                width: 68px;
                background-color: #0f172a !important;
                color: #f8fafc !important;
                overflow-x: hidden;
                overflow-y: auto;
                z-index: 1030;
            }
            .sidebar-vertical:hover,
            .sidebar-vertical:focus-within {
                width: 255px;
                box-shadow: 8px 0 24px rgba(15, 23, 42, 0.22) !important;
            }
            .sidebar-vertical .sidebar-text,
            .sidebar-vertical .sidebar-section-label,
            .sidebar-vertical .sidebar-chevron {
                opacity: 0;
                width: 0;
                max-width: 0;
                overflow: hidden;
                white-space: nowrap;
                transition: opacity 0.18s ease;
            }
            .sidebar-vertical:hover .sidebar-text,
            .sidebar-vertical:focus-within .sidebar-text,
            .sidebar-vertical.show .sidebar-text,
            .sidebar-vertical.offcanvas-show .sidebar-text {
                opacity: 1 !important;
                width: auto !important;
                max-width: none !important;
                overflow: visible !important;
                color: #f8fafc !important;
            }
            .sidebar-vertical:hover .sidebar-section-label,
            .sidebar-vertical:focus-within .sidebar-section-label,
            .sidebar-vertical.show .sidebar-section-label,
            .sidebar-vertical.offcanvas-show .sidebar-section-label {
                opacity: 1 !important;
                width: auto !important;
                max-width: none !important;
                overflow: visible !important;
                color: #94a3b8 !important;
            }
            .sidebar-vertical:hover .sidebar-chevron,
            .sidebar-vertical:focus-within .sidebar-chevron,
            .sidebar-vertical.show .sidebar-chevron,
            .sidebar-vertical.offcanvas-show .sidebar-chevron {
                opacity: 1 !important;
                width: auto !important;
                max-width: none !important;
                overflow: visible !important;
            }
            .sidebar-vertical:not(:hover):not(:focus-within) .sidebar-submenu {
                display: none !important;
            }
            .sidebar-vertical:not(:hover):not(:focus-within) .sidebar-nav .nav-link {
                justify-content: center;
                padding-left: 0;
                padding-right: 0;
            }
        }
        @media (max-width: 991.98px) {
            .sidebar-vertical .sidebar-text {
                opacity: 1 !important;
                width: auto !important;
                max-width: none !important;
                overflow: visible !important;
                color: #f8fafc !important;
            }
            .sidebar-vertical .sidebar-section-label {
                opacity: 1 !important;
                width: auto !important;
                max-width: none !important;
                overflow: visible !important;
                color: #94a3b8 !important;
            }
            .sidebar-vertical .sidebar-chevron {
                opacity: 1 !important;
                width: auto !important;
                max-width: none !important;
                overflow: visible !important;
            }
        }
        .sidebar-section-label {
            font-size: 0.68rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #94a3b8 !important;
            padding: 0.75rem 0.75rem 0.35rem;
        }
        .sidebar-nav {
            --bs-nav-link-color: #f1f5f9;
            --bs-nav-link-hover-color: #ffffff;
        }
        .sidebar-nav .nav-link {
            color: #f1f5f9 !important;
            font-size: 0.875rem;
            font-weight: 500;
            padding: 0.6rem 0.75rem;
            border-radius: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            white-space: nowrap;
            transition: all 0.16s ease;
        }
        .sidebar-nav .nav-link:hover {
            color: #ffffff !important;
            background-color: rgba(255, 255, 255, 0.12) !important;
        }
        .sidebar-nav .nav-link.active {
            color: #ffffff !important;
            background-color: #2563eb !important;
            font-weight: 600;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.35);
        }
        .sidebar-nav .nav-link.active i {
            color: #ffffff !important;
        }
        .sidebar-submenu .nav-link {
            color: #e2e8f0 !important;
            padding-left: 2.35rem;
            font-size: 0.82rem;
            padding-top: 0.45rem;
            padding-bottom: 0.45rem;
        }
        .sidebar-submenu .nav-link:hover {
            color: #ffffff !important;
            background-color: rgba(255, 255, 255, 0.12) !important;
        }
        .main-workspace {
            flex-grow: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
        }
        .mobile-topbar {
            background-color: #0f172a;
            color: #ffffff;
        }

        .content-wrapper {
            flex: 1;
        }

        .border-dashed { border-style: dashed !important; }

        /* =========================================================
           SISTEMA UNIFICADO DE CONTROLES SEGMENTADOS (SOPLADO / CPUs / PORTÁTILES)
           ========================================================= */
        .segmented-group .btn {
            font-size: 0.875rem;
            font-weight: 500;
            padding: 0.42rem 0.65rem;
            background-color: #ffffff;
            border: 1px solid #cbd5e1;
            color: #475569;
            box-shadow: none !important;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }
        .segmented-group .btn:hover {
            background-color: #f8fafc;
            border-color: #94a3b8;
            color: #0f172a;
        }

        /* Verde -> Sí / Funcional / Almacén / Nueva */
        .btn-check:checked + .btn-outline-success-soft,
        input[type="radio"].btn-check:checked + label.btn-outline-success-soft {
            background-color: #198754 !important;
            border-color: #198754 !important;
            color: #ffffff !important;
            font-weight: 600 !important;
        }

        /* Rojo -> No / Baja / Sala Bajas */
        .btn-check:checked + .btn-outline-danger-soft,
        input[type="radio"].btn-check:checked + label.btn-outline-danger-soft {
            background-color: #dc3545 !important;
            border-color: #dc3545 !important;
            color: #ffffff !important;
            font-weight: 600 !important;
        }

        /* Celeste legible -> Diagnóstico / Intervención / Sala Dban / Hallazgos */
        .btn-check:checked + .btn-outline-sky-soft,
        input[type="radio"].btn-check:checked + label.btn-outline-sky-soft,
        input[type="checkbox"].btn-check:checked + label.btn-outline-sky-soft {
            background-color: #e0f2fe !important;
            border-color: #0284c7 !important;
            color: #0369a1 !important;
            font-weight: 700 !important;
        }

        /* Ámbar alto contraste -> Novedad / Garantía / Sala Garantías / Pendiente */
        .btn-check:checked + .btn-outline-warning-soft,
        input[type="radio"].btn-check:checked + label.btn-outline-warning-soft {
            background-color: #fef3c7 !important;
            border-color: #d97706 !important;
            color: #92400e !important;
            font-weight: 700 !important;
        }

        /* Neutro oscuro -> IT */
        .btn-check:checked + .btn-outline-dark-soft,
        input[type="radio"].btn-check:checked + label.btn-outline-dark-soft {
            background-color: #334155 !important;
            border-color: #334155 !important;
            color: #ffffff !important;
            font-weight: 600 !important;
        }

        .form-section-title {
            font-size: 0.78rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #64748b;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 0.45rem;
            margin-bottom: 1rem;
        }

        .upload-dropzone-subtle {
            border: 1px dashed #cbd5e1;
            background-color: #f8fafc;
            border-radius: 0.65rem;
            transition: all 0.2s ease;
            cursor: pointer;
        }
        .upload-dropzone-subtle:hover {
            border-color: #0284c7;
            background-color: #f0f9ff;
        }
    </style>
    @yield('styles')
</head>
<body>
    <div class="app-shell">
        {{-- SIDEBAR VERTICAL IZQUIERDO RESPONSIVE (Auto-expandible al pasar el mouse) --}}
        <aside class="sidebar-vertical offcanvas-lg offcanvas-start d-flex flex-column p-2 shadow" tabindex="-1" id="sidebarNavegacion" aria-labelledby="sidebarLabel">
            <div class="d-flex align-items-center justify-content-between px-2 py-2 mb-2 border-bottom border-secondary border-opacity-25">
                <a href="{{ route('dashboard') }}" class="text-white text-decoration-none fw-bold d-flex align-items-center gap-2 fs-5">
                    <span class="bg-primary rounded-2 d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width: 36px; height: 36px;">
                        <i class="fa-solid fa-microchip text-white fs-6"></i>
                    </span>
                    <span id="sidebarLabel" class="sidebar-text">Control CPUs</span>
                </a>
                <button type="button" class="btn-close btn-close-white d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#sidebarNavegacion" aria-label="Cerrar menú"></button>
            </div>

            <div class="flex-grow-1 overflow-y-auto sidebar-nav">
                <div class="sidebar-section-label">Principal</div>
                <ul class="nav flex-column gap-1">
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}" title="Dashboard">
                            <i class="fa-solid fa-gauge-high fa-fw flex-shrink-0"></i>
                            <span class="sidebar-text">Dashboard</span>
                        </a>
                    </li>
                </ul>

                <div class="sidebar-section-label mt-2">Operación</div>
                <ul class="nav flex-column gap-1">
                    @can('cpus.registrar')
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('equipos.*') ? 'active' : '' }}" href="{{ route('equipos.create') }}" title="CPU">
                            <i class="fas fa-desktop fa-fw text-info flex-shrink-0"></i>
                            <span class="sidebar-text">CPU</span>
                        </a>
                    </li>
                    @endcan

                    @can('soplado.registrar')
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('soplado.*') ? 'active' : '' }}" href="{{ route('soplado.create') }}" title="Soplado">
                            <i class="fa-solid fa-wind fa-fw text-success flex-shrink-0"></i>
                            <span class="sidebar-text">Soplado</span>
                        </a>
                    </li>
                    @endcan

                    @can('portatiles.registrar')
                    @php $portatilActivo = request()->routeIs('portatiles.*'); @endphp
                    <li class="nav-item">
                        <a class="nav-link justify-content-between {{ $portatilActivo ? 'text-white' : '' }}" data-bs-toggle="collapse" href="#menuPortatiles" role="button" aria-expanded="{{ $portatilActivo ? 'true' : 'false' }}" title="Portátiles">
                            <span class="d-flex align-items-center gap-2">
                                <i class="fas fa-laptop fa-fw text-warning flex-shrink-0"></i>
                                <span class="sidebar-text">Portátiles</span>
                            </span>
                            <i class="fas fa-chevron-down small opacity-75 sidebar-chevron"></i>
                        </a>
                        <div class="collapse sidebar-submenu mt-1 {{ $portatilActivo ? 'show' : '' }}" id="menuPortatiles">
                            <ul class="nav flex-column gap-1">
                                <li class="nav-item">
                                    <a class="nav-link {{ request()->routeIs('portatiles.create') ? 'active' : '' }}" href="{{ route('portatiles.create') }}">
                                        <i class="fas fa-plus-circle text-primary"></i>
                                        <span class="sidebar-text">Nuevo Diagnóstico</span>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ request()->routeIs('portatiles.evidencia') ? 'active' : '' }}" href="{{ route('portatiles.evidencia') }}">
                                        <i class="fas fa-camera text-warning"></i>
                                        <span class="sidebar-text">Subir Evidencia</span>
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </li>
                    @endcan

                    {{-- Monitores y Diademas ocultos por estar en construcción --}}
                    @can('modulo.en_construccion')
                    <li class="nav-item">
                        <a class="nav-link" href="{{ route('monitores.create') }}">
                            <i class="fa-solid fa-desktop fa-fw text-info flex-shrink-0"></i>
                            <span class="sidebar-text">Monitores</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="{{ route('diademas.create') }}">
                            <i class="fa-solid fa-headset fa-fw text-info flex-shrink-0"></i>
                            <span class="sidebar-text">Diademas</span>
                        </a>
                    </li>
                    @endcan
                </ul>

                @canany(['inventario.ver', 'cargue_masivo.ejecutar', 'trazabilidad.ver', 'metas.configurar', 'usuarios.ver'])
                <div class="sidebar-section-label mt-2">Administración</div>
                <ul class="nav flex-column gap-1">
                    @can('inventario.ver')
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('inventario.*') ? 'active' : '' }}" href="{{ route('inventario.index') }}" title="Inventario">
                            <i class="fa-solid fa-boxes-stacked fa-fw text-light opacity-75 flex-shrink-0"></i>
                            <span class="sidebar-text">Inventario</span>
                        </a>
                    </li>
                    @endcan
                    @can('cargue_masivo.ejecutar')
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('cargue-masivo.*') ? 'active' : '' }}" href="{{ route('cargue-masivo.index') }}" title="Cargue Masivo">
                            <i class="fa-solid fa-cloud-arrow-up fa-fw text-light opacity-75 flex-shrink-0"></i>
                            <span class="sidebar-text">Cargue Masivo</span>
                        </a>
                    </li>
                    @endcan
                    @can('trazabilidad.ver')
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('trazabilidad.*') ? 'active' : '' }}" href="{{ route('trazabilidad.index') }}" title="Trazabilidad">
                            <i class="fa-solid fa-clock-rotate-left fa-fw text-light opacity-75 flex-shrink-0"></i>
                            <span class="sidebar-text">Trazabilidad</span>
                        </a>
                    </li>
                    @endcan
                    @can('metas.configurar')
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('metas.*') ? 'active' : '' }}" href="{{ route('metas.index') }}" title="Metas por Módulo">
                            <i class="fa-solid fa-bullseye fa-fw text-light opacity-75 flex-shrink-0"></i>
                            <span class="sidebar-text">Metas por Módulo</span>
                        </a>
                    </li>
                    @endcan
                    @can('usuarios.ver')
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('usuarios.*') ? 'active' : '' }}" href="{{ route('usuarios.index') }}" title="Usuarios">
                            <i class="fa-solid fa-users-gear fa-fw text-light opacity-75 flex-shrink-0"></i>
                            <span class="sidebar-text">Usuarios</span>
                        </a>
                    </li>
                    @endcan
                </ul>
                @endcanany
            </div>

            {{-- Perfil fijado al pie --}}
            <div class="pt-2 mt-2 border-top border-secondary border-opacity-25 dropup">
                <a href="#" class="d-flex align-items-center justify-content-center justify-content-lg-start gap-2 text-white text-decoration-none p-2 rounded-3 bg-white bg-opacity-10 dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="{{ auth()->user()->nombre ?? 'Usuario' }}">
                    <i class="fa-solid fa-user-shield text-info flex-shrink-0 mx-auto mx-lg-1"></i>
                    <span class="small fw-semibold text-truncate sidebar-text">{{ auth()->user()->nombre ?? 'Usuario' }}</span>
                </a>
                <ul class="dropdown-menu dropdown-menu-dark w-100 shadow mb-1">
                    <li>
                        <span class="dropdown-item-text small text-secondary">
                            {{ auth()->user()->usuario ?? '' }} ({{ auth()->user()->rol ?? 'analista' }})
                        </span>
                    </li>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <button type="button" class="dropdown-item small" data-bs-toggle="modal" data-bs-target="#modalCambiarPasswordPropia">
                            <i class="fa-solid fa-key me-2 text-warning"></i> Cambiar mi contraseña
                        </button>
                    </li>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="dropdown-item small text-danger">
                                <i class="fa-solid fa-right-from-bracket me-2"></i> Cerrar sesión
                            </button>
                        </form>
                    </li>
                </ul>
            </div>
        </aside>

        {{-- ÁREA PRINCIPAL --}}
        <div class="main-workspace">
            <header class="mobile-topbar d-lg-none px-3 py-2 d-flex align-items-center justify-content-between sticky-top shadow-sm">
                <button class="btn btn-outline-light btn-sm d-flex align-items-center gap-2" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebarNavegacion" aria-controls="sidebarNavegacion">
                    <i class="fas fa-bars"></i>
                    <span class="small fw-semibold">Menú</span>
                </button>
                <span class="fw-bold small"><i class="fa-solid fa-microchip text-primary me-1"></i> Control CPUs</span>
                <span class="badge bg-primary bg-opacity-25 text-info small">{{ \Illuminate\Support\Str::words(auth()->user()->nombre ?? 'Usuario', 2, '') }}</span>
            </header>

            <main class="content-wrapper flex-grow-1 p-3 p-md-4">
                <div class="@yield('container_class', 'container')">
                    @if (session('msg'))
                        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
                            <i class="fa-solid fa-circle-check me-2"></i>{{ session('msg') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    @endif
                    @if (session('error'))
                        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
                            <i class="fa-solid fa-triangle-exclamation me-2"></i>{{ session('error') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    @endif
                    @if ($errors->any())
                        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
                            <i class="fa-solid fa-triangle-exclamation me-2"></i>Verifica los errores del formulario.
                            <ul class="mb-0 mt-2">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    @endif

                    @yield('content')
                </div>
            </main>
        </div>
    </div>

    <!-- Modal cambiar contraseña propia -->
    <div class="modal fade" id="modalCambiarPasswordPropia" tabindex="-1" aria-labelledby="modalCambiarPasswordPropiaLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-dark text-white py-3 px-4">
                    <h5 class="modal-title fs-6 fw-bold mb-0" id="modalCambiarPasswordPropiaLabel">
                        <i class="fa-solid fa-key me-2 text-warning"></i>Cambiar Mi Contraseña
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form action="{{ route('usuarios.cambiar_password') }}" method="POST">
                    @csrf
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label class="form-label fw-bold small">Contraseña Actual *</label>
                            <input type="password" name="password_actual" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold small">Nueva Contraseña *</label>
                            <input type="password" name="password_nueva" class="form-control" required minlength="8">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold small">Confirmar Nueva Contraseña *</label>
                            <input type="password" name="password_confirmar" class="form-control" required minlength="8">
                        </div>
                    </div>
                    <div class="modal-footer bg-light px-4 py-3">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary btn-sm fw-bold">Actualizar Contraseña</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    @yield('scripts')
    @stack('scripts')
</body>
</html>
