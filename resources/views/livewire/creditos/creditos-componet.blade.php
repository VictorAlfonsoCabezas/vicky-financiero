<div class="savings-module loans-module">
    <div class="savings-heading">
        <div>
            <div class="text-muted small mb-1">SOCIOS / CR&Eacute;DITOS</div>
            <h1>Cr&eacute;ditos de clientes</h1>
            <p>Selecciona un cliente para simular un pr&eacute;stamo o consultar sus cr&eacute;ditos.</p>
        </div><a href="/prestamos" class="btn btn-outline-primary"><i class="fa fa-sliders-h me-2"></i>Tipos de pr&eacute;stamo</a>
    </div>
    <div class="row g-3">
        <div class="col-12 col-xl-3 savings-sidebar">
            <div class="card">
                <div class="card-header">
                    <h2 class="h5 mb-3">Lista de clientes</h2><input type="search" wire:model.debounce.350ms="search" class="form-control" placeholder="Nombre o documento" aria-label="Buscar cliente por nombre o documento">
                </div>
                <div class="card-body p-0">
                    <div wire:loading.delay wire:target="search,seleccionarCliente,gotoPage" class="p-3 text-primary" role="status">Cargando clientes...</div>
                    <ul class="nav nav-pills flex-column">
                        @forelse ($clientes as $cli)
                        <li class="nav-item" wire:key="credit-customer-{{ $cli->id }}"><button type="button" wire:click="seleccionarCliente({{ $cli->id }})" class="nav-link savings-customer {{ $id_seleccionado == $cli->id ? 'is-selected' : '' }}" aria-pressed="{{ $id_seleccionado == $cli->id ? 'true' : 'false' }}"><i class="fa fa-user me-1"></i><strong>{{ $cli->apellidos }} {{ $cli->nombres }}</strong><br><small>{{ $cli->numero_documento }}</small>@if($id_seleccionado == $cli->id)<span class="savings-customer-selected"><i class="fa fa-check-circle me-1"></i>Cliente seleccionado</span>@endif</button></li>
                        @empty<li class="p-4 text-muted">No se encontraron clientes.</li>@endforelse
                    </ul>{{ $clientes->links() }}
                </div>
            </div>
        </div>
        @if (!$id_seleccionado)<div class="col-12 col-xl-9">
            <div class="card p-5 text-center text-muted"><i class="fa fa-user-circle fs-1 mb-3"></i>
                <h2 class="h5">Selecciona un cliente</h2>
                <p class="mb-0">Busca por nombre, apellido o documento para consultar sus cr&eacute;ditos.</p>
            </div>
        </div>@endif
        @if ($this->id_seleccionado !== 0)
        <div class="col-12 col-xl-9">
            <div class="card">
                <div class="card-header">
                    <div class="loan-customer-summary">
                        <div><span class="text-muted small">CLIENTE SELECCIONADO</span>
                            <h2 class="h5 mt-1 mb-1">{{ $apellidos }} {{ $nombres }}</h2><span class="text-muted">{{ optional($cliente)->numero_documento }} &middot; {{ $telefono ?: 'Sin teléfono' }}</span>
                        </div><span class="badge bg-primary">{{ $totalCreditos }} cr&eacute;ditos</span>
                    </div>
                    <div class="loan-tabs mt-3"><button type="button" wire:click="abrirCreditos" class="btn {{ $mostrarSimulador ? 'btn-primary' : 'savings-secondary-action' }}" aria-pressed="{{ $mostrarSimulador ? 'true' : 'false' }}"><i class="fa fa-calculator me-2"></i>Simulador</button><button type="button" wire:click="abrirListaCreditos" class="btn {{ $mostrarListaCreditos ? 'btn-primary' : 'savings-secondary-action' }}" aria-pressed="{{ $mostrarListaCreditos ? 'true' : 'false' }}"><i class="fa fa-list me-2"></i>Lista de cr&eacute;ditos</button></div>
                </div>
                @if ($this->mostrarSimulador)
                <div class="card-body" style="background-color: #ededf3;">
                    <div class="tab-content">
                        @if ($errors->any())
                        <div class="callout callout-warning">
                            <h5>Verifica estas observaciones.</h5>
                            @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                            @endforeach
                        </div>
                        @endif
                        <div class="post">
                            <h5>Creditos<i class="fa fa-edit"></i></h5>
                            <div class="user-block">

                                <span class="username">
                                    <a>{{ $this->nombres }} {{ $this->apellidos }}</a>
                                </span>
                                <span class="description">Contacto {{ $this->telefono }}</span>
                                <span class="username">
                                    <a>Total Créditos {{ $this->totalCreditos }}</a>
                                </span>
                            </div>
                            <div class="user-block">

                                <span class="username">
                                    <a>Número de cuotas: {{ $this->cuotas_simulador }}</a>
                                </span>
                                <span class="username">
                                    <a>Total interés a pagar {{ $this->interesSuma }}</a>
                                </span>
                            </div>
                            <div class="row  mt-3">
                                <div class="col-12 col-md-4">
                                    <label class="small">Valor</label>
                                    <div class="input-group input-group-sm">
                                        <input id="valor_simulador" type="number" wire:model="valor_simulador" class="form-control" placeholder="Valor">
                                    </div>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="small">Cuotas</label>
                                    <div class="input-group input-group-sm">
                                        <input id="cuotas_simulador" type="number" wire:model="cuotas_simulador" class="form-control" placeholder="Número de Cuotas">
                                    </div>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="small">Fecha Prestamo</label>
                                    <div class="input-group input-group-sm">
                                        <input id="fecha_prestamo" type="date" wire:model="fecha_prestamo" class="form-control" placeholder="Fecha Prestamo">
                                    </div>
                                </div>

                            </div>
                            <div class="row  mt-3">
                                <div class="col-12 col-md-4">
                                    <label class="small">Tipo </label>
                                    <select id="tipo_simulador" wire:model="tipo_simulador" class="form-control form-control-sm" wire:change="obtenerDatos" wire:key="tipo_simulador">
                                        <option value=""> --SELECCIONE--</option>
                                        <option value="F">FRANCESA (CUOTA FIJA)</option>
                                        <option value="A">ALEMANA (CAPITAL FIJO)</option>
                                    </select>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="small">Prestamo </label>
                                    <select id="prestamo_simulador" wire:model="prestamo_simulador" class="form-control form-control-sm" wire:change="obtenerDatosCredito" wire:key="prestamo_simulador">
                                        <option value=""> --SELECCIONE--</option>
                                        @foreach ($opcionesPrestamo as $opcion)
                                        <option value="{{ $opcion->id }}">{{ $opcion->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="small">Valor Ahorrar</label>
                                    <div class="input-group input-group-sm">
                                        <input id="valor_ahorrar_credito" type="number" wire:model="valor_ahorrar_credito" class="form-control" placeholder="Valor">
                                    </div>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="small">Generar </label>
                                    <select wire:model="generar" class="form-control form-control-sm" wire:change="obtenerDatosFamilares" wire:key="generar">
                                        <option value=""> --SELECCIONE--</option>
                                        <option value="0">Simular</option>
                                        <option value="1">Crear</option>
                                    </select>
                                </div>

                            </div>
                            <hr>
                            <label class="small">GARANTES </label>
                            <div class="form-group">
                                <table style="width: 100%;">
                                    <tr>
                                        <td style="width: 80%;">
                                            <div class="form-group">
                                                <label class="small">Garante</label>
                                                <select id="garante" wire:model="garante" class="form-control form-control-sm">
                                                    <option value=""> --SELECCIONE--</option>
                                                    @foreach($garantes as $garante)
                                                    <option value="{{ $garante->id }}">{{ $garante->apellidos }} {{ $garante->nombres }} - {{ $garante->numero_documento }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        </td>
                                        <td style="width: 20%;padding-top: 14px;">
                                            <a wire:click="agregarGarante()" class="btn bg-success btn-xs" style="color: white;">
                                                <i class="fa fa-plus"></i>
                                            </a>

                                        </td>
                                    </tr>
                                    <tr>

                                    </tr>
                                </table>
                            </div>
                            <div class="form-group">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Garante</th>
                                            <th>Cónyuge</th>
                                            <th>Acción</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($this->garantesArreglo as $garante)
                                        <tr>
                                            <td>{{$garante['customerName']}}</td>
                                            <td>{{$garante['customerConyugeNombre']}}</td>
                                            <td>
                                                <a wire:click="eliminarGarante({{ $garante['customerId'] }})" class="btn bg-danger btn-xs" style="color: white;">
                                                    <i class="fa fa-plus"></i>
                                                </a>
                                            </td>
                                        </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            <hr>
                            <div class="row  mt-3">

                                <div class="user-block">
                                    <span class="username">
                                        <a>{{ $this->mensajeCreacion }}</a>
                                    </span>
                                </div>

                                @if ($this->verBtnGenerar == true)
                                <div class="col-12">
                                    <button type="button" wire:click="simular" class="btn btn-block btn-primary btn-xs" wire:loading.attr="disabled">Generar</button>
                                </div>
                                @endif
                            </div>
                            <div class="row  mt-3">
                                @if ($this->verPdf == true)
                                <div class="col-12">
                                    <!-- <a href="{{ URL::to('/creditos/pdfLetras/' . $this->valor_simulador . '/' . $this->cuotas_simulador . '/' . $this->fecha_prestamo . '/' . $this->tipo_simulador . '/' . $this->prestamo_simulador . '/' . $this->generar . '/' . $this->id_seleccionado . '/' . $this->codigoPrestamo) }}" class="btn btn-info btn-xs" style="color: white;"><i class="fas fa-eye"></i></a>-->
                                    <a wire:click="generarPdfLetrasCreditos" class="btn btn-info btn-xs" style="color: white;"><i class="fas fa-eye"></i></a>
                                </div>
                                @endif
                            </div>
                            <hr>
                            <div class="row  mt-3">
                                <table class="table table-striped table-valign-middle">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Fecha Vencimiento</th>
                                            <th>Interés del período</th>
                                            @if ($this->diarioLetras == false)
                                            <th>Capital Amortizado</th>
                                            @endif
                                            @if($this->tipo_simulador != "A")
                                            <th>Fondo de Desgravamen</th>
                                            @endif
                                            <th>Cuota a pagar</th>
                                            @if ($this->diarioLetras == false)
                                            <th>Saldo remanente </th>
                                            @endif
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($this->listaLetras as $letras)
                                        <tr>
                                            <td class="small">
                                                {{ $letras['cuotas'] }}
                                            </td>
                                            <td class="small">
                                                {{ $letras['fechas'] }}
                                            </td>
                                            <td class="small">
                                                {{ $letras['interes'] }}
                                            </td>
                                            @if ($this->diarioLetras == false)
                                            <td class="small">
                                                {{ $letras['amoritizado'] }}
                                            </td>
                                            @endif
                                            @if($this->tipo_simulador != "A")
                                            <td class="small">
                                                {{ $letras['desgravamen'] }}
                                            </td>
                                            @endif
                                            <td class="small">
                                                {{ $letras['cuotaPago'] }}
                                            </td>
                                            @if ($this->diarioLetras == false)
                                            <td class="small">
                                                {{ $letras['deuda'] }}
                                            </td>
                                            @endif
                                        </tr>
                                        @endforeach

                                    </tbody>
                                </table>
                            </div>

                        </div>

                    </div>
                </div>
                @endif

                @if ($this->mostrarListaCreditos)
                <div class="card-body" style="background-color: #ededf3;">
                    <div class="tab-content">

                        <div class="card-body table-responsive p-0">
                            <div class="user-block">
                                <span class="username">
                                    <a>{{ $this->nombres }} {{ $this->apellidos }}</a>
                                </span>
                                <span class="description">Contacto {{ $this->telefono }}</span>
                                <span class="username">
                                    <a>Total Créditos {{ $this->totalCreditos }}</a>
                                </span>
                            </div>
                            <table class="table table-striped table-valign-middle">
                                <thead>
                                    <tr>
                                        <th>CODE</th>
                                        <th>PRESTAMO</th>
                                        <th>CUOTAS</th>
                                        <th>TIPO</th>
                                        <th>VALOR CREDITO</th>
                                        <th>VALOR GASTOS</th>
                                        <th>DEBE</th>
                                        <th>MORA PENDIENTE</th>
                                        <th>TOTAL</th>
                                        <th>ESTADO</th>
                                        <th>DOCUMENTACION</th>
                                        <th>ACCIONES</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($listaCreditos as $credit)
                                    <tr>
                                        <td class="small">
                                            <b>
                                                {{ $credit->code }}
                                            </b>
                                            @if(Auth::user()->eliminar_creditos)
                                            <a class="btn btn-xs btn-danger" title="Negar Credito {{ $credit->id }}" wire:click="borrarTodoCredito({{ $credit->id }})" style="color: white;">
                                                <i class="far fa-trash-alt" style="color: white;"></i> Borrar
                                            </a>
                                            @endif


                                        </td>
                                        <td>
                                            {{ $credit->nombrePrestamo }}
                                        </td>
                                        <td>
                                            {{ $credit->cuotas_pagar }}
                                        </td>
                                        <td class="small">
                                            {{ $credit->tipo_pago }}
                                        </td>
                                        <td>
                                            $ {{ $credit->valor_solicitado }}
                                        </td>
                                        <td>
                                            $ {{ $credit->suma_valores_gastos_prestamo }}
                                        </td>
                                        <td>
                                            $ {{ $credit->valorDeve }}
                                        </td>
                                        <td>
                                            $ {{ number_format($credit->mora_pendiente ?? 0, 2) }}
                                        </td>
                                        <td>
                                            $ {{ number_format($credit->valorDeve + ($credit->mora_pendiente ?? 0), 2) }}
                                        </td>
                                        <td>
                                            @if ($credit->totalLetrasImpagas > 0)
                                            <span class="badge bg-{{ config('constants.STATUS_PRESTAMO.' . $credit->status . '.color') }}">
                                                {{ config('constants.STATUS_PRESTAMO.' . $credit->status . '.label') }}
                                            </span>
                                            @else
                                            <span class="badge bg-success"> PAGADO </span>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            @if ($credit->status == 'ENTREGADO' || $credit->status =='APROBADO' || $credit->status =='ENPRUEBA')
                                            <a class="btn btn-xs btn-info" href="{{ URL::to('credit/printDetalleCredito/' . $credit->id) }}" title="Tabla de Amortización">
                                                <i class="far fa-file-pdf"></i>
                                            </a>
                                            @if ($credit->contrato)
                                            <a class="btn btn-xs btn-info" wire:click="exportarContrato({{ $credit->id }})" title="Contrato">
                                                <i class="far fa-file-pdf"></i>
                                            </a>
                                            @endif

                                            @if ($credit->letraCambio)
                                            <a class="btn btn-xs btn-success" href="{{ URL::to('credit/print/letra/' . $credit->id) }}" title="Letra de Cambio">
                                                <i class="far fa-file-alt"></i>
                                            </a>
                                            @endif
                                            @if ($credit->pagare)
                                            <a class="btn btn-xs btn-warning" href="{{ URL::to('credit/print/pagare/' . $credit->id) }}" title="Pagaré">
                                                <i class="far fa-file-alt"></i>
                                            </a>
                                            @endif
                                            <a class="btn btn-xs btn-danger" href="{{ URL::to('credit/pdfVerEncaje/' . $credit->id) }}" title="Encaje">
                                                <i class="far fa-file-alt"></i>
                                            </a>
                                            @elseif($credit->totalLetrasImpagas == 0)
                                            <a class="btn btn-xs btn-info" href="{{ URL::to('credit/printDetalleCredito/' . $credit->id) }}" title="Tabla de Amortización">
                                                <i class="far fa-file-pdf"></i>
                                            </a>
                                            @if ($credit->letraCambio)
                                            <a class="btn btn-xs btn-success" href="{{ URL::to('credit/print/letra/' . $credit->id) }}" title="Letra de Cambio">
                                                <i class="far fa-file-alt"></i>
                                            </a>
                                            @endif
                                            @if ($credit->pagare)
                                            <a class="btn btn-xs btn-warning" href="{{ URL::to('credit/print/pagare/' . $credit->id) }}" title="Pagaré">
                                                <i class="far fa-file-alt"></i>
                                            </a>
                                            @endif
                                            <a class="btn btn-xs btn-danger" href="{{ URL::to('credit/pdfVerEncaje/' . $credit->id) }}" title="Encaje">
                                                <i class="far fa-file-alt"></i>
                                            </a>
                                            @endif
                                        </td>
                                        <td class="text-center">

                                            @if($credit->status == 'APROBADO')
                                            @if(Auth::user()->permiso_reversar_creditos)



                                            <a wire:click="notificacionReversoCredito({{ $credit->id }})" class="btn btn-xs btn-warning" style="color: white;">
                                                <i class="fas fa-thumbs-down"></i> Reversar Aprobación
                                            </a>

                                            @endif
                                            @endif

                                            @if($credit->valor_liquidar > 0)
                                            @if ($credit->totalLetrasImpagas > 0)
                                            <a wire:click="novacionNotificar({{ $credit->id }})" class="btn btn-xs btn-success" style="color: white;">
                                                <i class="fas fa-hand-holding-usd"></i>Pagar Valores
                                            </a>
                                            @endif
                                            @endif

                                            @if($credit->valor_novacion > 0)
                                            <a class="btn btn-xs btn-info" data-bs-toggle="modal" data-bs-target="#modalGeneral4" title="Pago Crédito" wire:click="generarNuevoNovacion({{ $credit->id }})" style="color: white;">
                                                <i class="far fa-money-bill-alt"></i>Generar Novación
                                            </a>

                                            @endif

                                            @if ($credit->totalLetrasImpagas > 0)
                                            @if ($credit->status == 'APROBADO')
                                            <a data-bs-toggle="modal" data-bs-target="#modalGeneral6" class="btn btn-xs btn-success" title="Entregar credito {{ $credit->code }}" wire:click="entregarDineroModal({{ $credit->id }})" style="color: white;">
                                                <i class="fas fa-hand-holding-usd" style="color: white;"></i> Entregar Dinero
                                            </a>
                                            @endif
                                            @if ($credit->status == 'ENPRUEBA')
                                            <button disabled class="btn btn-xs btn-secondary" title="Crédito en prueba. Faltan pagos de encaje/cuotas para el desembolso.">
                                                <i class="fas fa-hand-holding-usd"></i> Entregar Dinero
                                            </button>
                                            @endif
                                            <!--@if ($credit->status == 'ENTREGADO' || $credit->status == 'ENPRUEBA')
                                            <a class="btn btn-xs btn-danger" data-bs-toggle="modal" data-bs-target="#modalPagos" title="Pago Crédito" wire:click="cargarDatosPrestamo({{ $credit->id }})" style="color: white;">
                                                <i class="far fa-money-bill-alt"></i> Pagar
                                            </a>
                                            @if(Auth::user()->permiso_credito_aprobar)
                                            <a class="btn btn-xs btn-info" data-bs-toggle="modal" data-bs-target="#modalGeneral3" title="Pago Crédito" wire:click="cargarDatosNovacion({{ $credit->id }})" style="color: white;">
                                                <i class="far fa-money-bill-alt"></i> Novación
                                            </a>
                                            @endif
                                            <a class="btn btn-xs btn-dark" data-bs-toggle="modal" data-bs-target="#modalGeneral5" title="Liquidar Credito" wire:click="liquidarDeuda({{ $credit->id }})" style="color: white;">
                                                <i class="fas fa-unlock-alt"></i> Liquidar Credito
                                            </a>
                                            @endif-->
                                            @if ($credit->status == 'ENTREGADO' || $credit->status == 'ENPRUEBA')

                                            @if ($credit->liquidacion_pendiente > 0)

                                            <span class="badge bg-warning" style="padding: 8px; font-size: 11px;">
                                                <i class="fas fa-clock"></i> Liquidación en Revisión
                                            </span>

                                            @else

                                            <a class="btn btn-xs btn-danger" data-bs-toggle="modal" data-bs-target="#modalPagos" title="Pago Crédito" wire:click="cargarDatosPrestamo({{ $credit->id }})" style="color: white;">
                                                <i class="far fa-money-bill-alt"></i> Pagar
                                            </a>

                                            @if(Auth::user()->permiso_credito_aprobar)
                                            <a class="btn btn-xs btn-info" data-bs-toggle="modal" data-bs-target="#modalGeneral3" title="Pago Crédito" wire:click="cargarDatosNovacion({{ $credit->id }})" style="color: white;">
                                                <i class="far fa-money-bill-alt"></i> Novación
                                            </a>
                                            @endif

                                            <a class="btn btn-xs btn-dark" data-bs-toggle="modal" data-bs-target="#modalGeneral5" title="Liquidar Credito" wire:click="liquidarDeuda({{ $credit->id }})" style="color: white;">
                                                <i class="fas fa-unlock-alt"></i> Liquidar Credito
                                            </a>

                                            @endif

                                            @endif
                                            @if ($credit->status == 'PENDIENTE')
                                            @if(Auth::user()->permiso_credito_aprobar)
                                            <a class="btn btn-xs btn-success" title="Aprobar Credito {{ $credit->code }}" wire:click="aprobarCredito({{ $credit->id }})" style="color: white;">
                                                <i class="fas fa-user-check" style="color: white;"></i> Aprobar
                                            </a>
                                            <a data-bs-toggle="modal" data-bs-target="#modalGeneral2" class="btn btn-xs btn-info" title="Editar Credito {{ $credit->code }}" style="color: white" wire:click="editarCredito({{ $credit->id }})">
                                                <i class="fas fa-pen-fancy"></i> Editar
                                            </a>
                                            @endif
                                            <a class="btn btn-xs btn-danger" title="Negar Credito {{ $credit->code }}" wire:click="negarCredito({{ $credit->id }})" style="color: white;">
                                                <i class="far fa-trash-alt" style="color: white;"></i> Rechazar
                                            </a>
                                            @endif
                                            @else
                                            <a class="btn btn-xs btn-success" wire:click="generatePdfLiquidado({{ $credit->id }})" title="Recibo de Pago">
                                                <i class="far fa-file-alt"></i>
                                            </a>

                                            @endif
                                            <a data-bs-toggle="modal" data-bs-target="#modalGeneral1" wire:click="seleccionarCredito({{ $credit->id }})" class="btn btn-xs btn-warning" title="Archivos del credito" aria-label="Archivos del credito">
                                                <i class="fa fa-paperclip"></i>
                                            </a>
                                        </td>

                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                    </div>
                </div>
                @endif
                @if ($this->mostrarCalificacion)
                <div class="card-body" style="background-color: #ededf3;">
                    <div class="tab-content">
                        @if ($errors->any())
                        <div class="callout callout-warning">
                            <h5>Verifica estas observaciones.</h5>
                            @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                            @endforeach
                        </div>
                        @endif
                        <div class="post">
                            <div class="row  mt-3">
                                <div class="col-12 col-md-4">
                                    <label class="small">Ingresos Fijo</label>
                                    <div class="input-group input-group-sm">
                                        <input id="ingresos_netos" type="number" wire:model="ingresos_netos" class="form-control" placeholder="Ingresos Netos">
                                    </div>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="small">Gastos Fijos</label>
                                    <div class="input-group input-group-sm">
                                        <input id="gastos_mensuales" type="number" wire:model="gastos_mensuales" class="form-control" placeholder="Gastos Mensuales">
                                    </div>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="small">Activos</label>
                                    <div class="input-group input-group-sm">
                                        <input id="activos" type="number" wire:model="activos" class="form-control" placeholder="Activos">
                                    </div>
                                </div>
                            </div>
                            <div class="row  mt-3">
                                <div class="col-12 col-md-4">
                                    <label class="small">Pasivos</label>
                                    <div class="input-group input-group-sm">
                                        <input id="pasivos" type="number" wire:model="pasivos" class="form-control" placeholder="Pasivos">
                                    </div>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="small">Prestamo </label>
                                    <select id="tasa_interes" wire:model="tasa_interes" class="form-control form-control-sm">
                                        <option value=""> --SELECCIONE--</option>
                                        @foreach ($prestamosListado as $opcion)
                                        <option value="{{ $opcion->id }}">{{ $opcion->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="small">Plazo Prestamo</label>
                                    <div class="input-group input-group-sm">
                                        <input id="plazo_prestamo" type="number" wire:model="plazo_prestamo" class="form-control" placeholder="Plazo Prestamo">
                                    </div>
                                </div>
                            </div>
                            <hr>
                            <div class="row  mt-3">


                                <div class="col-12">
                                    <button type="button" wire:click="calcularCalificacion" class="btn btn-block btn-primary btn-xs" wire:loading.attr="disabled">Generar</button>
                                </div>

                            </div>
                            <div class="row  mt-3">




                            </div>

                        </div>
                    </div>
                </div>
                @endif
            </div>
        </div>
        @endif
    </div>

    {{-- MODAL PAGOS --}}
    <div wire:ignore.self class="modal fade" id="modalPagos" tabindex="-1"
        aria-labelledby="tituloModalPagos" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-xl modal-dialog-scrollable modal-fullscreen-xl-down">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title" id="tituloModalPagos">Letras del crédito <strong>{{ $this->headerPagoCode }}</strong></h4>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div wire:loading wire:target="cargarDatosPrestamo" role="status">Cargando letras del crédito…</div>
                    <div wire:loading.remove wire:target="cargarDatosPrestamo">
                        <div class="row g-3">
                            <div class="col-lg-7">
                                <div class="panel panel-inverse mb-0">
                                    <div class="panel-heading">
                                        <h5 class="panel-title" id="tituloDetalleLetras">Detalle de las letras</h5>
                                    </div>
                                    <div class="table-responsive overflow-auto border-bottom" style="max-height: 52vh;"
                                        tabindex="0" role="region" aria-labelledby="tituloDetalleLetras">
                                        <table class="table table-sm table-hover align-middle mb-0">
                                            <thead class="table-light sticky-top">
                                                <tr>
                                                    <th scope="col" class="ps-2">Cuota</th>
                                                    <th scope="col">Importes</th>
                                                    <th scope="col">Estado</th>
                                                    <th scope="col">Acciones</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @forelse ($this->detallePago as $detalle)
                                                <tr wire:key="modal-pagos-letra-{{ $detalle->id }}">
                                                    <th scope="row" class="ps-2">
                                                        <span class="d-block">N.º {{ $detalle->numero_cuota }}</span>
                                                        <time class="small fw-normal text-muted text-nowrap" datetime="{{ $detalle->date_vencimiento }}">
                                                            {{ $detalle->date_vencimiento }}
                                                        </time>
                                                    </th>
                                                    <td>
                                                        <div class="fw-bold text-nowrap">$ {{ number_format((float) $detalle->pago_general, 2) }} total</div>
                                                        <div class="small text-muted text-nowrap">Valor $ {{ number_format((float) $detalle->valor_cuota, 2) }}</div>
                                                        <div class="small text-muted text-nowrap">Mora $ {{ number_format((float) $detalle->interes_mora, 2) }}</div>
                                                        @if ($detalle->valor_pagado > 0)
                                                        <div class="small text-success text-nowrap">Pagado $ {{ number_format((float) $detalle->valor_pagado, 2) }}</div>
                                                        @endif
                                                    </td>
                                                    <td>
                                                        @switch($detalle->status)
                                                        @case('PENDIENTE')
                                                        <span class="badge bg-warning text-dark">{{ $detalle->status }}</span>
                                                        @break
                                                        @case('STAND BY')
                                                        <span class="badge bg-info">{{ $detalle->status }}</span>
                                                        @break
                                                        @case('PAGADA')
                                                        <span class="badge bg-success">{{ $detalle->status }}</span>
                                                        @break
                                                        @default
                                                        <span class="badge bg-secondary">{{ $detalle->status }}</span>
                                                        @endswitch
                                                        @if ($detalle->notificado >= 1)
                                                        <a class="d-block small mt-1" href="{{ URL::to('credit/pdfNotificaciones/' . $detalle->id . '/' . $this->customerID) }}">
                                                            Avisos ({{ $detalle->notificado }})
                                                        </a>
                                                        @endif
                                                    </td>
                                                    <td>
                                                        <div class="d-flex flex-wrap gap-1 align-items-center">
                                                            @if ($detalle->status == 'PAGADA')
                                                            <button type="button" class="btn btn-outline-success btn-sm" wire:click="envioWhatsapp({{ $detalle->id }})"
                                                                title="Enviar por WhatsApp" aria-label="Enviar por WhatsApp">
                                                                <i class="fab fa-whatsapp fa-fw" aria-hidden="true"></i>
                                                            </button>
                                                            <a class="btn btn-outline-secondary btn-sm" href="{{ URL::to('credit/pdfCuotaVer/' . $detalle->id . '/' . $this->customerID) }}"
                                                                title="Ver ticket PDF" aria-label="Ver ticket PDF">
                                                                <i class="fas fa-file-pdf fa-fw" aria-hidden="true"></i>
                                                            </a>
                                                            <button type="button" class="btn btn-outline-primary btn-sm" wire:click="imprimirTicket({{ $detalle->id }})"
                                                                data-bs-toggle="modal" data-bs-target="#modalGeneral7"
                                                                title="Imprimir ticket" aria-label="Imprimir ticket">
                                                                <i class="fas fa-print fa-fw" aria-hidden="true"></i>
                                                            </button>
                                                            @elseif ($detalle->status == 'PENDIENTE')
                                                            @if ($detalle->armado)
                                                            <button type="button" class="btn btn-primary btn-sm"
                                                                wire:click="consultarDatosLetra({{ $detalle->id }})"
                                                                wire:loading.attr="disabled" wire:target="consultarDatosLetra"
                                                                aria-label="Seleccionar cuota {{ $detalle->numero_cuota }} para pagar">
                                                                Pagar
                                                            </button>
                                                            @endif
                                                            <button type="button" class="btn btn-outline-secondary btn-sm"
                                                                wire:click="notificar({{ $detalle->id }}, '{{ $detalle->notificado }}')"
                                                                title="Notificar" aria-label="Notificar cuota {{ $detalle->numero_cuota }}">
                                                                <i class="fas fa-bell fa-fw" aria-hidden="true"></i>
                                                            </button>
                                                            @endif
                                                        </div>
                                                    </td>
                                                </tr>
                                                @empty
                                                <tr>
                                                    <td colspan="4" class="py-3 text-center text-muted">Sin letras registradas</td>
                                                </tr>
                                                @endforelse
                                            </tbody>
                                        </table>
                                    </div>
                                    @if (count($this->detallePago) > 0)
                                    <div class="d-flex flex-wrap justify-content-between gap-1 px-2 py-2 small text-muted">
                                        <span>Letras: {{ count($this->detallePago) }}</span>
                                        @if (count($this->detallePago) > 4)
                                        <span><i class="fas fa-arrow-down me-1" aria-hidden="true"></i>Desplázate dentro de la tabla para ver más</span>
                                        @endif
                                    </div>
                                    @endif
                                </div>
                            </div>

                            <div class="col-lg-5">
                                <div class="panel panel-inverse mb-3">
                                    <div class="panel-heading">
                                        <h5 class="panel-title">
                                            Detalle de pago
                                            @if ($this->numeroDeLetra)
                                            · Cuota {{ $this->numeroDeLetra }}
                                            @endif
                                        </h5>
                                    </div>
                                    <div class="panel-body">
                                        <div class="row g-2">
                                            <div class="col-sm-6">
                                                <label class="form-label" for="fechaPagoModalPagos">Fecha de pago</label>
                                                <input id="fechaPagoModalPagos" type="date" wire:model="fechaPagoLetra" class="form-control form-control-sm" readonly>
                                            </div>
                                            <div class="col-sm-6">
                                                <label class="form-label" for="moraModalPagos">Interés de mora</label>
                                                <input id="moraModalPagos" type="text" wire:model="interesMora" wire:blur="actualizarValorPagar" class="form-control form-control-sm">
                                            </div>
                                            @if ($company->genera_gastos_cobranza)
                                            <div class="col-sm-6">
                                                <label class="form-label" for="cobranzaModalPagos">Gastos de cobranza</label>
                                                <input id="cobranzaModalPagos" type="text" wire:model="gasto_cobranza" wire:blur="actualizarValorPagar"
                                                    class="form-control form-control-sm" readonly>
                                            </div>
                                            @endif
                                            <div class="col-sm-6">
                                                <label class="form-label" for="ahorroModalPagos">Valor de ahorro</label>
                                                <input id="ahorroModalPagos" type="text" wire:model="valor_ahorro" class="form-control form-control-sm" disabled>
                                            </div>
                                            <div class="col-sm-6">
                                                <label class="form-label fw-bold" for="valorSugeridoModalPagos">Valor sugerido a pagar</label>
                                                <input id="valorSugeridoModalPagos" type="text" wire:model="valorPagarLetra" class="form-control form-control-sm fw-bold" disabled>
                                            </div>
                                            @if ($this->descLetra)
                                            <div class="col-12">
                                                <p class="small text-muted mb-0">{!! $this->descLetra !!}</p>
                                            </div>
                                            @endif
                                            <div class="col-12">
                                                <label class="form-label" for="observacionModalPagos">Observación</label>
                                                <input id="observacionModalPagos" type="text" wire:model="observacionPagoLetra" class="form-control form-control-sm">
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="panel panel-inverse mb-0">
                                    <div class="panel-heading">
                                        <h5 class="panel-title">Formas de pago y abonos</h5>
                                    </div>
                                    <div class="panel-body">
                                        <div class="row g-2 align-items-end">
                                            <div class="col-sm-6">
                                                <label class="form-label" for="formaModalPagos">Forma de pago</label>
                                                <select id="formaModalPagos" wire:model="formaPago" class="form-select form-select-sm">
                                                    <option value="">Seleccione</option>
                                                    @foreach ($formasPago as $forma)
                                                    <option value="{{ $forma->id }}">{{ $forma->nombre }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-sm-6">
                                                <label class="form-label" for="bancoModalPagos">Banco</label>
                                                <select id="bancoModalPagos" wire:model="banco_pago_id" class="form-select form-select-sm">
                                                    <option value="">Seleccione</option>
                                                    @foreach ($bancos as $banco)
                                                    <option value="{{ $banco->id }}">{{ $banco->nombre }} {{ $banco->numero_cuenta }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            @if ($mostrarComprobante)
                                            <div class="col-12">
                                                <label class="form-label" for="comprobanteModalPagos">Número de comprobante</label>
                                                <input id="comprobanteModalPagos" type="text" wire:model="numero_comprobante" class="form-control form-control-sm">
                                            </div>
                                            @endif
                                            <div class="col">
                                                <label class="form-label" for="valor_forma_pago">Valor</label>
                                                <input id="valor_forma_pago" type="number" step="0.01" wire:model="valor_forma_pago" class="form-control form-control-sm">
                                            </div>
                                            <div class="col-auto">
                                                <button type="button" wire:click="agregarFormaPago()" wire:loading.attr="disabled" wire:target="agregarFormaPago"
                                                    class="btn btn-sm btn-outline-success">
                                                    <i class="fas fa-plus me-1" aria-hidden="true"></i>Agregar
                                                </button>
                                            </div>
                                        </div>

                                        @if ($this->formasPagarCredito)
                                        <div class="table-responsive mt-3">
                                            <table class="table table-sm align-middle mb-0">
                                                <thead>
                                                    <tr>
                                                        <th scope="col">Forma</th>
                                                        <th scope="col">Comprobante</th>
                                                        <th scope="col" class="text-end">Valor</th>
                                                        <th scope="col" class="text-end">Acción</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach ($this->formasPagarCredito as $index => $forma)
                                                    <tr>
                                                        <td>{{ $forma['formaName'] }}</td>
                                                        <td>{{ $forma['numero_comprobante'] ?? '' }}</td>
                                                        <td class="text-end text-nowrap">$ {{ number_format((float) $forma['valor'], 2) }}</td>
                                                        <td class="text-end">
                                                            <button type="button" wire:click="eliminarFormaPagar({{ $index }})"
                                                                class="btn btn-sm btn-outline-danger" aria-label="Quitar forma de pago">
                                                                <i class="fas fa-trash-alt" aria-hidden="true"></i>
                                                            </button>
                                                        </td>
                                                    </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                        @endif
                                    </div>
                                </div>

                                @if ($this->verCuentaAhorroPrestamo)
                                <div class="alert alert-danger mt-3 mb-0" role="alert">Configura una cuenta de ahorro para continuar con el pago.</div>
                                @endif
                                @if ($errors->any())
                                <div class="alert alert-warning mt-3 mb-0" role="alert">
                                    <ul class="mb-0">
                                        @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                                @endif
                                @if ($mensaje)
                                <div class="alert alert-danger mt-3 mb-0" role="alert">{{ $mensaje }}</div>
                                @endif
                                @if (!$this->verBotonlistaPrestamos)
                                <div class="alert alert-warning mt-3 mb-0" role="alert">Abre una caja para poder registrar el pago.</div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-white" data-bs-dismiss="modal" wire:click="reiniciarVista()">Cerrar</button>
                    <button type="button" class="btn btn-success" wire:click="realizarPago()"
                        wire:loading.attr="disabled" wire:target="cargarDatosPrestamo,consultarDatosLetra,realizarPago">
                        <i class="fas fa-money-bill-alt me-1" aria-hidden="true"></i>Pagar
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- MODAL ARCHIVOS --}}
    <div wire:ignore.self class="modal fade" id="modalGeneral1" style="display: none;" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title"> Archivos</h4>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <form>
                    <div class="modal-body">
                        @if ($errors->any())
                        <div class="callout callout-warning">
                            <h5>Verifica estas observaciones.</h5>
                            @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                            @endforeach
                        </div>
                        @endif
                        <div class="row mb-4">
                            <div class="col-12">
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-12 col-md-6">
                                            <div class="form-group">
                                                <label for="exampleInputEmail1">Nombre Archivo</label>
                                                <input type="text" class="form-control" wire:model="descripcion" placeholder="Nombre del Archivo">
                                            </div>
                                        </div>
                                        <div class="col-12 col-md-6">
                                            <div class="form-group">
                                                <label for="exampleInputFile">Archivo</label>
                                                <div class="input-group">
                                                    <div class="custom-file">
                                                        <input onchange="validateFile(this)" type="file" class="custom-file-input" wire:model.defer="archivo" id="exampleInputFile">
                                                        <label class="custom-file-label" for="exampleInputFile">Elegir
                                                            Archivo</label>
                                                    </div>
                                                    <div class="input-group-append">
                                                        <span class="input-group-text" wire:click="subirArchivo()">Subir</span>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="card-body p-0">
                                    <table class="table table-sm">
                                        <tbody>
                                            @foreach ($filesCreditos as $fil)
                                            @if ($fil->formato == 'doc' || $fil->formato == 'docx')
                                            <tr>
                                                <td>
                                                    <a href="{{ $fil->path }}" class="btn-link text-secondary" target="_blank"><i class="far fa-fw fa-file-word"></i>
                                                        {{ $fil->descripcion }} </a>
                                                </td>
                                                <td>
                                                    <a href="{{ $fil->path }}" target="_blank">
                                                        <i class="fa fa-download" aria-hidden="true"></i>
                                                    </a>
                                                </td>
                                                <td class="text-center"><a class="btn btn-danger btn-xs text-white" wire:click="eliminarFile({{ $fil->id }})"><i class="fa fa-times" aria-hidden="true"></i>
                                                        Eliminar</a></td>
                                            </tr>
                                            @elseif ($fil->formato == 'pdf')
                                            <tr>
                                                <td>
                                                    <a href="{{ $fil->path }}" class="btn-link text-secondary" target="_blank"><i class="fa fa-file-pdf" aria-hidden="true"></i>
                                                        {{ $fil->descripcion }} </a>
                                                </td>
                                                <td>
                                                    <a href="{{ $fil->path }}" target="_blank">
                                                        <i class="fa fa-download" aria-hidden="true"></i>
                                                    </a>
                                                </td>
                                                <td class="text-center"><a class="btn btn-danger btn-xs text-white" wire:click="eliminarFile({{ $fil->id }})"><i class="fa fa-times text-white" aria-hidden="true"></i> Eliminar</a></td>
                                            </tr>
                                            @elseif ($fil->formato == 'jpg' || $fil->formato == 'jpeg' || $fil->formato == 'png' || $fil->formato == 'gif')
                                            <tr>
                                                <td>
                                                    <a href="{{ $fil->path }}" class="btn-link text-secondary" target="_blank"><i class="far fa-fw fa-image "></i>
                                                        {{ $fil->descripcion }} </a>
                                                </td>
                                                <td>
                                                    <a href="{{ $fil->path }}" target="_blank">
                                                        <i class="fa fa-download" aria-hidden="true"></i>
                                                    </a>
                                                </td>
                                                <td class="text-center"><a class="btn btn-danger btn-xs text-white" wire:click="eliminarFile({{ $fil->id }})"><i class="fa fa-times text-white" aria-hidden="true"></i> Eliminar</a></td>
                                            </tr>
                                            @endif
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>

                            </div>
                        </div>
                    </div>
                    <div class="modal-footer justify-content-between">
                        <button type="button" class="btn btn-default" data-bs-dismiss="modal">Cerrar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- MODAL EDITAR CREDITO --}}
    <div wire:ignore.self class="modal fade" id="modalGeneral2" style="display: none;" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title"> EDITAR CREDITO {{ $this->codigoEdit }}</h4>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <form>
                    <div class="modal-body">
                        @if ($errors->any())
                        <div class="callout callout-warning">
                            <h5>Verifica estas observaciones.</h5>
                            @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                            @endforeach
                        </div>
                        @endif
                        <div class="row">
                            <div class="row col-12">
                                <div class="col-12 col-md-4">
                                    <label class="small">Valor</label>
                                    <div class="input-group input-group-sm">
                                        <input id="valorEditar" type="number" wire:model="valorEditar" class="form-control" placeholder="Valor">
                                    </div>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="small">Cuotas</label>
                                    <div class="input-group input-group-sm">
                                        <input id="cuotasEditar" type="number" wire:model="cuotasEditar" class="form-control" placeholder="Número de Cuotas">
                                    </div>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="small">Fecha Prestamo</label>
                                    <div class="input-group input-group-sm">
                                        <input id="fechaEditar" type="date" wire:model="fechaEditar" class="form-control" placeholder="Fecha Prestamo">
                                    </div>
                                </div>

                            </div>
                            <div class="row col-12">
                                <div class="col-12 col-md-4">
                                    <label class="small">Tipo </label>
                                    <select id="tipoCreditoEditar" wire:model="tipoCreditoEditar" class="form-control form-control-sm" wire:change="obtenerDatos" wire:key="tipoCreditoEditar">
                                        <option value=""> --SELECCIONE--</option>
                                        <option value="F">FRANCESA</option>
                                        <option value="A">ALEMANA</option>
                                    </select>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="small">Prestamo </label>
                                    <select id="prestamoEditar" wire:model="prestamoEditar" class="form-control form-control-sm">
                                        <option value="" selected> --SELECCIONE--</option>
                                        @foreach ($opcionesPrestamoEditar as $opcion)
                                        <option value="{{ $opcion->id }}">{{ $opcion->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="small">Porcentaje interes</label>
                                    <div class="input-group input-group-sm">
                                        <input id="porcentajeEditar" type="number" wire:model="porcentajeEditar" class="form-control" placeholder="0.00" step="0.01">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer justify-content-between">
                        <button type="button" class="btn btn-default" data-bs-dismiss="modal">Cerrar</button>
                        <a class="btn btn-success" data-bs-dismiss="modal" title="Editar" wire:click="guardarEdicionPrestamo()">
                            <i class="fas fa-save" style="color: white;"></i>
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>
    {{-- MODAL NOVACION --}}
    <div wire:ignore.self class="modal fade" id="modalGeneral3" tabindex="-1" aria-labelledby="tituloNovacion" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title" id="tituloNovacion">Novación de crédito</h4>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div wire:loading wire:target="cargarDatosNovacion" role="status">Cargando detalle del crédito…</div>
                    <div wire:loading.remove wire:target="cargarDatosNovacion">
                        @php($creditoNova = collect($listaCreditos)->firstWhere('id', $creditoIdnovacion))
                        @if ($creditoNova && $detalleNovacion)
                            @if ($errors->any())
                                <ul class="alert alert-warning ps-4">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            @endif
                            <div class="border rounded p-3 mb-3">
                                <div class="d-flex flex-wrap justify-content-between align-items-center">
                                    <strong>{{ $apellidos }} {{ $nombres }}</strong>
                                    <span class="badge bg-primary">Crédito {{ $creditoIdnovacionDatos }}</span>
                                </div>
                                <div class="small text-muted mb-2">{{ $creditoNova->nombrePrestamo }} · {{ $creditoNova->tipo_pago }}</div>
                                <div class="row">
                                    <div class="col-6"><small>Monto solicitado</small><br><strong>$ {{ number_format($creditoNova->valor_solicitado, 2) }}</strong></div>
                                    <div class="col-6"><small>Cuotas pendientes</small><br><strong>{{ $detalleNovacion['pendientes'] }} de {{ $creditoNova->cuotas_pagar }}</strong></div>
                                </div>
                            </div>
                            <h5 class="h6">Cargos calculados por vencimiento</h5>
                            <div class="table-responsive">
                                <table class="table table-sm text-end text-nowrap small">
                                    <thead class="table-light">
                                        <tr><th class="text-start">Cuotas</th><th>Interés</th><th>Mora</th><th>Desgravamen</th><th>Total</th></tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($detalleNovacion['cargos'] as $grupo => $cargos)
                                            <tr>
                                                <th class="text-start" scope="row">{{ $grupo }} ({{ $cargos[0] }})</th>
                                                @foreach (array_slice($cargos, 1) as $cargo)
                                                    <td>$ {{ number_format($cargo, 2) }}</td>
                                                @endforeach
                                                <td><strong>$ {{ number_format(array_sum(array_slice($cargos, 1)), 2) }}</strong></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <h5 class="h6">Valores de la novación</h5>
                            <div class="row g-2">
                                @foreach (['valorVencido' => 'Valores vencidos', 'valorCumplido' => 'Valores cumplidos (hoy)', 'valorCapitalAmortizado' => 'Capital amortizado'] as $campo => $etiqueta)
                                    <div class="col-md-4">
                                        <label for="{{ $campo }}" class="small">{{ $etiqueta }}</label>
                                        <div class="input-group">
                                            <span class="input-group-text">$</span>
                                            <input id="{{ $campo }}" type="number" step="0.01" wire:model="{{ $campo }}" class="form-control">
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <div class="row mx-0 mt-3 py-2 bg-light rounded" aria-live="polite">
                                <div class="col-sm-6">
                                    <small>A liquidar (vencidos + cumplidos)</small>
                                    <div class="h5 mb-0">$ {{ number_format((float) $valorVencido + (float) $valorCumplido, 2) }}</div>
                                </div>
                                <div class="col-sm-6 mt-2 mt-sm-0">
                                    <small>Capital a novar</small>
                                    <div class="h5 text-success mb-0">$ {{ number_format((float) $valorCapitalAmortizado, 2) }}</div>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
                <div class="modal-footer justify-content-between">
                    <button type="button" class="btn btn-default" data-bs-dismiss="modal">Cerrar</button>
                    @if ($creditoNova && $detalleNovacion)
                        <button type="button" class="btn btn-success" data-bs-dismiss="modal" wire:click="guardarNovacion()" wire:loading.attr="disabled">
                            <i class="fas fa-save me-1"></i> Generar novación
                        </button>
                    @endif
                </div>
            </div>
        </div>
    </div>
    {{-- MODAL NOVACION Generar--}}
    <div wire:ignore.self class="modal fade" id="modalGeneral4" style="display: none;" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title"> GENERAR NUEVO CREDITO DE NOVACION CON LOS VALORES {{$this->valorprestamoNova }}</h4>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <form>
                    <div class="modal-body">
                        @if ($errors->any())
                        <div class="callout callout-warning">
                            <h5>Verifica estas observaciones.</h5>
                            @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                            @endforeach
                        </div>
                        @endif
                        <div class="row">
                            <div class="row col-12">
                                <div class="col-12 col-md-4">
                                    <label class="small">Cuotas</label>
                                    <div class="input-group input-group-sm">
                                        <input id="cuotasNovaNuew" type="number" wire:model="cuotasNovaNuew" class="form-control" placeholder="">
                                    </div>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="small">Tipo </label>
                                    <select id="tipoNovaCredito" wire:model="tipoNovaCredito" class="form-control form-control-sm" wire:change="obtenerDatosNova" wire:key="tipoNovaCredito">
                                        <option value=""> --SELECCIONE--</option>
                                        <option value="F">FRANCESA</option>
                                        <option value="A">ALEMANA</option>
                                    </select>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="small">Prestamo </label>
                                    <select id="prestamoNova" wire:model="prestamoNova" class="form-control form-control-sm">
                                        <option value=""> --SELECCIONE--</option>
                                        @foreach ($opcionesPrestamo as $opcion)
                                        <option value="{{ $opcion->id }}">{{ $opcion->name }}</option>
                                        @endforeach
                                    </select>
                                </div>

                            </div>
                        </div>
                    </div>
                    <div class="modal-footer justify-content-between">
                        <button type="button" class="btn btn-default" data-bs-dismiss="modal">Cerrar</button>
                        <a class="btn btn-success" data-bs-dismiss="modal" title="GENERAR" wire:click="guardarCreditoNovacion()">
                            <i class="fas fa-save" style="color: white;"></i>
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>
    {{-- MODAL LIQUIDAR CREDITO--}}
    <div wire:ignore.self class="modal fade" id="modalGeneral5" tabindex="-1"
        aria-labelledby="tituloLiquidacion" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title" id="tituloLiquidacion">Liquidar crédito</h4>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div wire:loading wire:target="liquidarDeuda" role="status">Calculando liquidación…</div>
                    <div wire:loading.remove wire:target="liquidarDeuda">
                        @if ($errors->any())
                        <div class="alert alert-warning" role="alert">
                            <ul class="mb-0">
                                @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                        @endif

                        <div class="panel panel-inverse">
                            <div class="panel-heading">
                                <h5 class="panel-title">Cuotas pendientes</h5>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-panel table-striped align-middle mb-0 text-nowrap">
                                    <thead>
                                        <tr>
                                            <th scope="col">Cuota</th>
                                            <th scope="col">Vencimiento</th>
                                            <th scope="col" class="text-end">Capital</th>
                                            <th scope="col" class="text-end">Desgravamen</th>
                                            <th scope="col" class="text-end">Interés ordinario</th>
                                            <th scope="col" class="text-end">Interés de mora</th>
                                            <th scope="col" class="text-end">Total cuota</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @php($fechaActualLiquidar = date('Y-m-d'))
                                        @forelse ($this->detalleLiquidar as $cuota)
                                        <tr>
                                            <td>{{ $cuota['numero_cuota'] }}</td>
                                            <td>{{ $cuota['date_vencimiento'] }}</td>
                                            <td class="text-end">$ {{ number_format($cuota['capital_amortizado'], 2) }}</td>
                                            <td class="text-end">$ {{ number_format($cuota['fondo_desgravamen'], 2) }}</td>

                                            @if ($cuota['date_vencimiento'] > $fechaActualLiquidar && $cuota['interes'] == 0)
                                                <td class="text-end"><span class="badge bg-secondary">No aplica interés</span></td>
                                            @else
                                                <td class="text-end">$ {{ number_format($cuota['interes'], 2) }}</td>
                                            @endif
                                            <td class="text-end">$ {{ number_format($cuota['mora'], 2) }}</td>
                                            <td class="text-end fw-bold">$ {{ number_format($cuota['total'], 2) }}</td>
                                        </tr>
                                        @empty
                                        <tr>
                                            <td colspan="7" class="text-center text-muted">Sin cuotas pendientes</td>
                                        </tr>
                                        @endforelse
                                    </tbody>
                                    @if ($this->detalleLiquidar)
                                    <tfoot>
                                        <tr class="table-active fw-bold">
                                            <th scope="row" colspan="2">Totales</th>
                                            <td class="text-end">$ {{ number_format($this->capitalLiquidar, 2) }}</td>
                                            <td class="text-end">$ {{ number_format($this->desgravamenLiquidar, 2) }}</td>
                                            <td class="text-end">$ {{ number_format($this->interesLiquidar, 2) }}</td>
                                            <td class="text-end">$ {{ number_format($this->moraLiquidar, 2) }}</td>
                                            <td class="text-end">$ {{ number_format($this->totalLiquidar, 2) }}</td>
                                        </tr>
                                    </tfoot>
                                    @endif
                                </table>
                            </div>
                        </div>

                        @if ($this->detalleLiquidar)
                        <div class="row g-3">
                            <div class="col-lg-5">
                                <div class="panel panel-inverse mb-0">
                                    <div class="panel-heading">
                                        <h5 class="panel-title">Resumen de liquidación</h5>
                                    </div>
                                    <table class="table table-panel mb-0">
                                        <tbody>
                                            <tr>
                                                <th scope="row">Capital</th>
                                                <td class="text-end">$ {{ number_format($this->capitalLiquidar, 2) }}</td>
                                            </tr>
                                            <tr>
                                                <th scope="row">Fondo de desgravamen</th>
                                                <td class="text-end">$ {{ number_format($this->desgravamenLiquidar, 2) }}</td>
                                            </tr>
                                            <tr>
                                                <th scope="row">Interés ordinario</th>
                                                <td class="text-end">$ {{ number_format($this->interesLiquidar, 2) }}</td>
                                            </tr>
                                            <tr>
                                                <th scope="row">Interés de mora</th>
                                                <td class="text-end">$ {{ number_format($this->moraLiquidar, 2) }}</td>
                                            </tr>
                                        </tbody>
                                        <tfoot>
                                            <tr class="table-active fw-bold">
                                                <th scope="row">Total a pagar</th>
                                                <td class="text-end">$ {{ number_format($this->totalLiquidar, 2) }}</td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            </div>
                            <div class="col-lg-7">
                                <div class="panel panel-inverse mb-0">
                                    <div class="panel-heading">
                                        <h5 class="panel-title">Formas de pago</h5>
                                    </div>
                                    <div class="panel-body">
                                        <div class="row g-2 align-items-end">
                                            <div class="col-sm">
                                                <label class="form-label" for="formaPagoLiquidar">Forma de pago</label>
                                                <select id="formaPagoLiquidar" wire:model="formaPagoLiquidar" class="form-select form-select-sm">
                                                    <option value="">Seleccione</option>
                                                    @foreach ($formasPago as $forma)
                                                    <option value="{{ $forma->id }}">{{ $forma->nombre }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-sm">
                                                <label class="form-label" for="valor_forma_pago_liquidar">Valor</label>
                                                <input id="valor_forma_pago_liquidar" type="number" min="0.01" step="0.01"
                                                    wire:model.defer="valor_forma_pago_liquidar" class="form-control form-control-sm">
                                            </div>
                                            @if ($this->mostrarComprobante && $this->formaPagoLiquidar)
                                            <div class="col-12">
                                                <label class="form-label" for="bancoLiquidar">Banco</label>
                                                <select id="bancoLiquidar" wire:model.defer="banco_pago_id" class="form-select form-select-sm">
                                                    <option value="">Seleccione</option>
                                                    @foreach ($bancos as $banco)
                                                    <option value="{{ $banco->id }}">{{ $banco->nombre }} {{ $banco->numero_cuenta }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label" for="comprobanteLiquidar">Número de comprobante</label>
                                                <input id="comprobanteLiquidar" type="text" wire:model.defer="numero_comprobante" class="form-control form-control-sm">
                                            </div>
                                            @endif
                                            <div class="col-auto">
                                                <button type="button" wire:click="agregarFormaPagoLiquidar" wire:loading.attr="disabled"
                                                    class="btn btn-sm btn-outline-success">
                                                    <i class="fas fa-plus me-1" aria-hidden="true"></i>Agregar
                                                </button>
                                            </div>
                                        </div>

                                        @if ($this->formasPagarCreditoLiquidar)
                                        <div class="table-responsive mt-3">
                                            <table class="table table-sm align-middle mb-0">
                                                <thead>
                                                    <tr>
                                                        <th scope="col">Forma</th>
                                                        <th scope="col" class="text-end">Valor</th>
                                                        <th scope="col" class="text-end">Acción</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach ($this->formasPagarCreditoLiquidar as $forma)
                                                    <tr>
                                                        <td>{{ $forma['formaName'] }}</td>
                                                        <td class="text-end">$ {{ number_format($forma['valor'], 2) }}</td>
                                                        <td class="text-end">
                                                            <button type="button" class="btn btn-sm btn-outline-danger"
                                                                wire:click="eliminarFormaPagarLiquidar({{ $forma['formaId'] }}, {{ json_encode($forma['formaName'], JSON_HEX_APOS | JSON_HEX_QUOT) }})"
                                                                aria-label="Quitar forma de pago">
                                                                <i class="fas fa-trash-alt" aria-hidden="true"></i>
                                                            </button>
                                                        </td>
                                                    </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>
                        @if (!$this->verBotonlistaPrestamos)
                        <div class="alert alert-warning mt-3 mb-0" role="alert">Abre una caja para poder registrar la liquidación.</div>
                        @endif
                        @endif
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-white" data-bs-dismiss="modal">Cerrar</button>
                    @if ($this->verBotonlistaPrestamos && $this->detalleLiquidar)
                    <button type="button" class="btn btn-success" wire:click="guardarLiquidacion"
                        wire:loading.attr="disabled" wire:target="guardarLiquidacion,liquidarDeuda">
                        <i class="fas fa-save me-1" aria-hidden="true"></i>Guardar liquidación
                    </button>
                    @endif
                </div>
            </div>
        </div>
    </div>
    {{-- MODAL ENTREGAR CREDITO--}}
    <div wire:ignore.self class="modal fade" id="modalGeneral6" style="display: none;" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title"> ENTREGAR EL DINERO DEL PRESTAMO </h4>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <form>
                    <div class="modal-body">
                        @if ($errors->any())
                        <div class="callout callout-warning">
                            <h5>Verifica estas observaciones.</h5>
                            @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                            @endforeach
                        </div>
                        @endif
                        <div class="row">
                            <div class="col-12 col-md-4">
                                <div class="card-body p-0">
                                    <div class="col-12">
                                        <label class="small">Forma Acreditación</label>
                                        <select wire:model="formaPagoEntregaCredito" class="form-control form-control-sm" wire:change="formaLiquidacionCredito">
                                            <option value=""> --SELECCIONE--</option>
                                            @foreach($formasPago as $value)
                                            <option value="{{ $value->id }}">{{ $value->nombre }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12 col-md-4">
                                <div class="card-body p-0">
                                    <div class="col-12">
                                        <label class="small">Bancos</label>
                                        <select class="form-control form-control-sm" wire:model="banco_id" @if($this->obligarCuentaInterna == 1 ) disabled @endif>
                                            <option value=""> --SELECCIONE--</option>
                                            @foreach ($bancos as $ban)
                                            <option value="{{ $ban->id }}">{{ $ban->nombre }} #{{(empty($ban->numero_cuenta) ? '' : $ban->numero_cuenta)}}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12 col-md-4">
                                <div class="card-body p-0">
                                    <div class="col-12">
                                        <label class="small">Cuenta a acreditar</label>
                                        <select id="cuenta_credito" wire:model="cuenta_credito" class="form-control form-control-sm" wire:key="cuenta_credito">
                                            <option value=""> --SELECCIONE--</option>
                                            @foreach ($this->cuentasDes as $opcion)
                                            <option value="{{ $opcion->id }}">{{$opcion->name .'-'.$opcion->codigo}}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                        @if($this->obligarCuentaInterna == 0 )
                        <div class="row">
                            <div class="col-12 col-md-6">
                                <label class="small">Documento Transacción</label>
                                <div class="input-group input-group-sm">
                                    <input id="documento_desembolso" type="number" wire:model="documento_desembolso" class="form-control" placeholder="Documento Transacción">
                                </div>
                            </div>
                        </div>
                        @endif
                    </div>
                    <div class="modal-footer justify-content-between">
                        <button type="button" class="btn btn-default" data-bs-dismiss="modal">Cerrar</button>

                        <a class="btn btn-success" wire:click="entregarDinero()">
                            <i class="fas fa-save" style="color: white;"></i>
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>
    {{-- MODAL TICKET LETRA--}}
    <div wire:ignore.self class="modal fade" id="modalGeneral7" style="display: none;" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title"> Ticket </h4>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <form>
                    <div class="modal-body">
                        <iframe id="pdfFrame" style="display: none; width: 100%; height: 600px;"></iframe>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>


<script>
    window.addEventListener('liquidacion-guardada', function() {
        const modal = bootstrap.Modal.getInstance(document.getElementById('modalGeneral5'));
        if (modal) modal.hide();
    });

    document.addEventListener('livewire:load', function() {
        initializeSelect2();
    });

    document.addEventListener('livewire:update', function() {
        initializeSelect2();
    });

    document.addEventListener('livewire:reconnected', function() {
        initializeSelect2();
    });

    function initializeSelect2() {
        $('.select2').select2();

        // Listener para cambiar el valor de Livewire al seleccionar una opción en Select2
        $('.select2').on('change', function(e) {
            var data = $(this).val();
            @this.set('garante', data);
        });
    }
    //Livewire evento whatsapp
    window.addEventListener('whatsapp', function(event) {
        var data = event.detail;
        var celular = data.telefono;
        var mensaje = data.mensaje;
        var baseUrl = 'https://web.whatsapp.com/send?phone=';
        var formattedPhoneNumber = celular.replace(/\s/g, '');
        var finalUrl = baseUrl + formattedPhoneNumber + '&text=' + encodeURIComponent(mensaje);
        var newWindow = window.open(finalUrl, '_blank', 'width=600,height=600');
        if (!newWindow || newWindow.closed || typeof newWindow.closed == 'undefined') {
            alert('Por favor, permita que se abra la ventana emergente para continuar.');
        }
    });

    function generarPdf() {
        var valor = $('#valor_simulador').val();
        var cuota = $('#cuotas_simulador').val();
        var fecha = $('#fecha_prestamo').val();
        var tipo = $('#tipo_simulador').val();
        var prestamo = $('#prestamo_simulador').val();
        console.log('ssaaasas');
        location.href = "{{ URL::to('creditos/letras') }}/" + valor + '/' + cuota + '/' + fecha + '/' + tipo + '/' +
            prestamo;
    }

    window.addEventListener('notificarAccion', function(event) {
        var cedito = event.detail.cedito;
        console.log(cedito);
        Swal.fire({
            title: 'Confirmar Novación del crédito ' + cedito.code + '',
            text: '¿Estás seguro de que deseas pagar la novación por el valor de ' + cedito.valor_liquidar + '?',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Aceptar',
            cancelButtonText: 'Cancelar'
        }).then((result) => {
            if (result.value) {
                Livewire.emit('pagarnovacion', cedito.id);
            }
        });
    });
    window.addEventListener('notificarAccionReversoCredito', function(event) {
        var cedito = event.detail.cedito;
        console.log(cedito);
        Swal.fire({
            title: 'Confirmar el reverso del crédito ' + cedito.code + '',
            text: '¿Estás seguro de que deseas reversar la aprobación de este crédito?',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Aceptar',
            cancelButtonText: 'Cancelar'
        }).then((result) => {
            if (result.value) {
                Livewire.emit('reversarCredito', cedito.id);
            }
        });
    });
    window.addEventListener('mostrar-pdf', event => {
        let pdfBase64 = event.detail.pdf;
        let pdfUrl = "data:application/pdf;base64," + pdfBase64;

        let iframe = document.getElementById('pdfFrame');
        iframe.src = pdfUrl;
        iframe.style.display = 'block';

        setTimeout(() => {
            iframe.contentWindow.print(); // Abrir opciones de impresión
        }, 500);
    });
</script>
