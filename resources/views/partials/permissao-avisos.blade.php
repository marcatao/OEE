{{-- Avisos embaixo de uma permissão (Segurança › Grupos e liberação direta no usuário): dados pessoais (restrita), perfil
     sem o qual ela não vale (`oee.permissoes_exigem_perfil`) e a explicação (`oee.permissoes_descricoes`). --}}
@if (in_array($chave, config('oee.permissoes_restritas', []), true)) <small class="erro">dados pessoais</small>@endif
@if ($perfilExigido = config('oee.permissoes_exigem_perfil', [])[$chave] ?? null)
  <small class="etiqueta alerta">só com o perfil {{ \App\Models\Usuario::perfisDisponiveis()[$perfilExigido]['rotulo'] ?? $perfilExigido }}</small>
@endif
@if ($descricao = config('oee.permissoes_descricoes', [])[$chave] ?? null)<small class="suave">{{ $descricao }}</small>@endif