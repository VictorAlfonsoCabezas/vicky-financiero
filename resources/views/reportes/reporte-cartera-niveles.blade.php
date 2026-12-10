<table>
    <thead>
        <tr>
            <th colspan="22">{{ $company->comercial_name }}</th>
        </tr>
        <tr>
            <th colspan="22">Vencimientos del {{ $desde }} al {{ $hasta }} · Corte al {{ $hasta }}</th>
        </tr>
        <tr>
            <th colspan="22">Días de gracia configurados: {{ $diasGracia ?: 'No aplica' }}</th>
        </tr>
        <tr>
            @foreach (['N.º socio', 'Identificación', 'Socio', 'Correo electrónico', 'Celular', 'Dirección', 'Código de crédito', 'Cuota n.º', 'Vencimiento', 'Días de gracia aplicados', 'Días de mora'] as $columna)
                <th rowspan="2" style="background-color: #dbe8f4;">{{ $columna }}</th>
            @endforeach
            @foreach ($niveles as $nivel)
                <th colspan="2" style="background-color: #dbe8f4;">{{ $nivel }}</th>
            @endforeach
            <th rowspan="2" style="background-color: #dbe8f4;">Total</th>
        </tr>
        <tr>
            @foreach ($niveles as $nivel)
                <th style="background-color: #dbe8f4;">Cuota</th>
                <th style="background-color: #dbe8f4;">Interés</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @foreach ($cuotas as $cuota)
            <tr>
                <td>{{ $cuota->customer_id }}</td>
                <td data-type="s">{{ $cuota->cedulaCliente }}</td>
                <td>{{ $cuota->nombreCliente }}</td>
                <td>{{ $cuota->correoCliente }}</td>
                <td data-type="s">{{ $cuota->celularCliente }}</td>
                <td>{{ $cuota->direccionCliente }}</td>
                <td data-type="s">{{ $cuota->code_folder_header }}</td>
                <td>{{ $cuota->numero_cuota }}</td>
                <td>{{ $cuota->date_vencimiento }}</td>
                <td>{{ $cuota->diasGraciaAplicados ?: 'No aplica' }}</td>
                <td>{{ $cuota->diasInteres }}</td>
                @foreach ($niveles as $indice => $nivel)
                    <td>{{ $cuota->nivelMora === $indice ? $cuota->valor_cuota : '' }}</td>
                    <td>{{ $cuota->nivelMora === $indice ? $cuota->valorInteres : '' }}</td>
                @endforeach
                <td>{{ $cuota->totalCartera }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
