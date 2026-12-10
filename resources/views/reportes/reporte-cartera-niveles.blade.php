<table>
    <thead>
        <tr>
            <th colspan="21">{{ $company->comercial_name }}</th>
        </tr>
        <tr>
            <th colspan="21">Vencimientos del {{ $desde }} al {{ $hasta }} · Corte al {{ $hasta }}</th>
        </tr>
        <tr>
            @foreach (['N.º socio', 'Identificación', 'Socio', 'Correo electrónico', 'Celular', 'Dirección', 'Código de crédito', 'Cuota n.º', 'Días de mora', 'Vencimiento'] as $columna)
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
                <td>{{ $cuota->diasInteres }}</td>
                <td>{{ $cuota->date_vencimiento }}</td>
                @foreach ($niveles as $indice => $nivel)
                    <td>{{ $cuota->nivelMora === $indice ? $cuota->valor_cuota : '' }}</td>
                    <td>{{ $cuota->nivelMora === $indice ? $cuota->valorInteres : '' }}</td>
                @endforeach
                <td>{{ $cuota->totalCartera }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
