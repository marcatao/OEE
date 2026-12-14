{{-- Chamada "Trabalhe conosco" no rodapé do site (App\Services\Site\SiteDinamico). --}}
<div class="foot-trabalhe">
      <div class="foot-trabalhe-texto">
        <strong>Trabalhe conosco</strong>
        <span>{{ $vagas > 0 ? ($vagas === 1 ? '1 vaga aberta agora.' : $vagas.' vagas abertas agora.') : 'Cadastre o seu currículo no nosso banco de talentos.' }}</span>
      </div>
      <a class="btn btn-line" href="/trabalhe-conosco/">{{ $vagas > 0 ? 'Ver oportunidades' : 'Enviar currículo' }}</a>
    </div>
