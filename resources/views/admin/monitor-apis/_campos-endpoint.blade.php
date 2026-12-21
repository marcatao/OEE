{{-- Campos de um endpoint monitorado (parâmetro: $e). --}}
<label>Método<select name="metodo">@foreach (\App\Models\MonitorApis\EndpointMonitorado::METODOS as $m)<option @selected($e->metodo === $m)>{{ $m }}</option>@endforeach</select></label>
<label>Caminho<input name="caminho" maxlength="300" required value="{{ $e->caminho }}" placeholder="/health"></label>
<label>Descrição<input name="descricao" maxlength="200" value="{{ $e->descricao }}"></label>
<label>Status esperado<input type="number" name="status_esperado" min="100" max="599" required value="{{ $e->status_esperado }}"></label>
<label>Intervalo (min)<input type="number" name="intervalo_min" min="1" max="1440" required value="{{ $e->intervalo_min }}"></label>
<label>Tempo máximo (s)<input type="number" name="timeout_s" min="1" max="30" required value="{{ $e->timeout_s }}"></label>
<label>Lento acima de (ms)<input type="number" name="latencia_alerta_ms" min="1" value="{{ $e->latencia_alerta_ms }}"></label>
<label class="mon-check"><input type="checkbox" name="monitorar" value="1" @checked($e->monitorar)> Monitorar</label>
