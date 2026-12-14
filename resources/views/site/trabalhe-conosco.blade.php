{{-- Página Trabalhe conosco do site público (miolo do bloco data-page="trabalhe", trocado pelo App\Services\Site\SiteDinamico).
     Usa as classes do próprio site (public/css/site.css) + public/css/portal-site.css (tc-*). Formulário enviado pelo
     public/js/portal-formularios.js para /site-api/curriculo (sem sessão: token assinado + armadilha + limite por IP). --}}
<div class="wrap tc">
  <div class="pagehead">
    <div class="h1-ico"><h2 data-h1>Trabalhe conosco</h2></div>
    <p class="sub">Faça parte de uma empresa 100% brasileira, com mais de 60 anos de história. Veja as oportunidades abertas
      ou deixe o seu currículo no nosso banco de talentos.</p>
  </div>

  <div class="tc-grade">
    <section class="tc-vagas" aria-labelledby="tc-vagas-titulo">
      <div class="tc-titulo">
        <h2 class="h3" id="tc-vagas-titulo">Oportunidades abertas</h2>
        <span class="tc-conta" aria-label="{{ $vagas->count() }} vagas abertas">{{ $vagas->count() }}</span>
      </div>

      @forelse ($vagas as $v)
        <details class="tc-vaga" id="vaga-{{ $v->id }}">
          <summary>
            <span class="tc-vaga-topo">
              <strong class="tc-vaga-nome">{{ $v->titulo }}</strong>
              <span class="tc-vaga-abrir" aria-hidden="true"></span>
            </span>
            <span class="tc-chips">
              @if ($v->area)<span class="tc-chip">{{ $v->area }}</span>@endif
              <span class="tc-chip">{{ $v->local }}</span>
              <span class="tc-chip">{{ $v->rotuloTipo() }}</span>
              <span class="tc-chip">{{ $v->rotuloModalidade() }}</span>
            </span>
          </summary>
          <div class="tc-vaga-corpo">
            <h3>Sobre a vaga</h3>
            <p>{!! nl2br(e($v->descricao)) !!}</p>
            @if ($v->requisitos)
              <h3>Requisitos</h3>
              <p>{!! nl2br(e($v->requisitos)) !!}</p>
            @endif
            @if ($v->beneficios)
              <h3>Benefícios</h3>
              <p>{!! nl2br(e($v->beneficios)) !!}</p>
            @endif
            <div class="tc-vaga-acoes">
              <button type="button" class="btn btn-primary" data-candidatar="{{ $v->id }}">Quero me candidatar</button>
              @if ($v->publicar_ate)<span class="note">Inscrições até {{ $v->publicar_ate->format('d/m/Y') }}</span>@endif
            </div>
          </div>
        </details>
      @empty
        <div class="tc-sem-vagas">
          <p><strong>No momento não temos vagas abertas.</strong></p>
          <p>Cadastre o seu currículo no banco de talentos: quando surgir uma oportunidade com o seu perfil, a nossa equipe
            de Recursos Humanos entra em contato.</p>
        </div>
      @endforelse

      <div class="tc-por-que">
        <h3>Por que a Alumbra</h3>
        <ul>
          <li>Empresa 100% brasileira, desde 1963</li>
          <li>Qualidade certificada pela ISO 9001</li>
          <li>Fábrica com 1.400 m² de área verde</li>
        </ul>
      </div>
    </section>

    <section class="tc-envio" id="tc-envio" aria-labelledby="tc-envio-titulo">
      <form class="form tc-form" id="form-curriculo" novalidate enctype="multipart/form-data">
        <div>
          <h2 class="h3" id="tc-envio-titulo">Envie o seu currículo</h2>
          <p class="note tc-sub">Leva menos de 2 minutos. Campos com * são obrigatórios.</p>
        </div>

        <label class="f">Vaga
          <select name="oportunidade_id" id="tcVaga">
            <option value="">Banco de talentos (sem vaga específica)</option>
            @foreach ($vagas as $v)
              <option value="{{ $v->id }}">{{ $v->titulo }}</option>
            @endforeach
          </select>
          <small class="tc-erro" data-erro="oportunidade_id"></small>
        </label>

        <label class="f" id="tcAreaCampo">Área de interesse
          <select name="area_interesse">
            <option value="">Escolha (opcional)</option>
            @foreach ($areas as $a)
              <option>{{ $a }}</option>
            @endforeach
          </select>
        </label>

        <div class="row2">
          <label class="f">Nome completo *
            <input name="nome" autocomplete="name" required maxlength="120">
            <small class="tc-erro" data-erro="nome"></small>
          </label>
          <label class="f">E-mail *
            <input name="email" type="email" autocomplete="email" required maxlength="150">
            <small class="tc-erro" data-erro="email"></small>
          </label>
        </div>
        <div class="row2">
          <label class="f">Telefone / WhatsApp *
            <input name="telefone" type="tel" autocomplete="tel" required maxlength="30" placeholder="(11) 90000-0000" inputmode="tel">
            <small class="tc-erro" data-erro="telefone"></small>
          </label>
          <label class="f">Cidade onde mora *
            <input name="cidade" autocomplete="address-level2" required maxlength="100" placeholder="Ex.: São Bernardo do Campo">
            <small class="tc-erro" data-erro="cidade"></small>
          </label>
        </div>
        <label class="f"><span>LinkedIn <span class="tc-opcional">(opcional)</span></span>
          <input name="linkedin" type="url" inputmode="url" maxlength="255" placeholder="linkedin.com/in/seu-nome">
          <small class="tc-erro" data-erro="linkedin"></small>
        </label>
        <label class="f"><span>Conte um pouco sobre você <span class="tc-opcional">(opcional)</span></span>
          <textarea name="mensagem" maxlength="1000" rows="4" placeholder="Experiência, objetivo profissional, disponibilidade…"></textarea>
          <small class="tc-contador" data-contador>0 / 1000</small>
          <small class="tc-erro" data-erro="mensagem"></small>
        </label>

        <div class="tc-arquivo" data-arquivo>
          <input type="file" name="arquivo" id="tcArquivo" accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required>
          <label for="tcArquivo" class="tc-arquivo-area">
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 15V4M7.5 8.5 12 4l4.5 4.5M5 15v3a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-3"/></svg>
            <span class="tc-arquivo-texto" data-arquivo-texto><strong>Anexe o seu currículo *</strong><span>Clique ou arraste o arquivo aqui · PDF, DOC ou DOCX até {{ $maxMb }} MB</span></span>
          </label>
          <button type="button" class="tc-arquivo-tirar" data-arquivo-tirar hidden aria-label="Tirar o arquivo">×</button>
          <small class="tc-erro" data-erro="arquivo"></small>
        </div>

        <input type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" class="tc-armadilha">
        <label class="check"><input type="checkbox" name="lgpd" required><span>Concordo com o uso dos meus dados neste processo
          seletivo e em vagas futuras por até 90 dias, conforme a <a href="/politica-privacidade-alumbra/" data-route="privacidade">política de privacidade</a> (Lei 13.709/2018). *</span></label>
        <small class="tc-erro" data-erro="lgpd"></small>

        <div class="tc-enviar">
          <button class="btn btn-primary" type="submit" data-enviar>Enviar currículo</button>
          <div class="tc-progresso" data-progresso hidden><span></span></div>
        </div>
        <p class="note tc-msg" id="tcErr" role="alert" aria-live="assertive"></p>
      </form>

      <div class="sucesso tc-sucesso" id="tcSucesso" hidden tabindex="-1">
        <h2>Currículo recebido!</h2>
        <p data-sucesso-texto>Obrigado pelo interesse em trabalhar na Alumbra. A nossa equipe vai analisar o seu perfil e entra em contato se houver uma oportunidade compatível.</p>
        <p style="margin-top:20px"><button type="button" class="btn btn-line" id="tcNovo">Enviar outro currículo</button></p>
      </div>
    </section>
  </div>

  <details class="lgpd tc-lgpd">
    <summary><h2 class="h3">Uso dos seus dados (LGPD)</h2></summary>
    <p>Estou ciente e de acordo com a solicitação, arquivamento e uso dos dados supracitados neste currículo, durante o período que durar o processo seletivo na empresa, até mesmo pós-processo seletivo para aproveitamento em vagas futuras, em um período máximo de 90 dias. Após este período, toda a documentação será descartada, seguindo os preceitos da Lei 13.709/2018.</p>
  </details>
  <p class="note" style="margin-top:28px"><a href="/empresa/">Conheça a Alumbra</a> · <a href="/contato/">Fale conosco</a> · <a href="/politica-privacidade-alumbra/">Política de privacidade</a></p>

  {{-- Elementos que o js/04-extras.js do site ainda procura (página antiga, com o e-mail para copiar). --}}
  <div hidden><b id="jobEmail2">selecao@alumbra.com.br</b><button type="button" id="copyMail2"></button><p id="copyOk2"></p></div>
</div>
