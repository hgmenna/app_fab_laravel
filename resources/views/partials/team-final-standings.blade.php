@php($finalRows = ($showFinalStandings ?? true) ? $service->finalRanking($sourceState ?? $state) : [])
@if(count($finalRows) || !$editable)
<section class="tc-section"><h2>Posiciones finales</h2>
@if(count($finalRows))
<div class="tc-scroll"><table><thead><tr><th>Puesto</th><th>Equipo</th></tr></thead><tbody>
@foreach($finalRows as $row)<tr><td>{{ $row['final_place'] }}</td><td>{{ $labels[$row['id']] ?? 'Equipo' }}</td></tr>@endforeach
</tbody></table></div>
@else
<div class="tc-empty">Sin resultados</div>
@endif
</section>
@endif
