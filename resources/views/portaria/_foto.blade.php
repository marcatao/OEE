{{-- Foto pela câmera do navegador (sem Flash): JPEG reduzido em base64 num campo escondido. --}}
<div class="largo portaria-camera" data-camera>
  <span class="rotulo-campo">Foto <small class="suave">(opcional)</small></span>
  <div class="portaria-camera-area">
    <video playsinline muted hidden aria-label="Imagem da câmera"></video>
    <img alt="Foto tirada" hidden class="portaria-foto">
    <canvas hidden></canvas>
  </div>
  <div class="acoes">
    <button class="botao secundario pequeno" type="button" data-camera-abrir>@include('layouts.partials.icone', ['nome' => 'camera']) Abrir câmera</button>
    <button class="botao pequeno" type="button" data-camera-tirar hidden>Tirar foto</button>
    <button class="botao secundario pequeno" type="button" data-camera-refazer hidden>Tirar de novo</button>
  </div>
  <small class="suave" data-camera-aviso></small>
  <input type="hidden" name="{{ $campo }}" value="">
</div>
@once
<script>
(function () {
  document.querySelectorAll('[data-camera]').forEach(function (caixa) {
    var video = caixa.querySelector('video'), img = caixa.querySelector('img'), canvas = caixa.querySelector('canvas');
    var campo = caixa.querySelector('input[type=hidden]'), aviso = caixa.querySelector('[data-camera-aviso]');
    var abrir = caixa.querySelector('[data-camera-abrir]'), tirar = caixa.querySelector('[data-camera-tirar]'), refazer = caixa.querySelector('[data-camera-refazer]');
    var fluxo = null;
    function parar() { if (fluxo) { fluxo.getTracks().forEach(function (t) { t.stop(); }); fluxo = null; } }
    async function ligar() {
      aviso.textContent = '';
      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { aviso.textContent = 'Este navegador não dá acesso à câmera.'; return; }
      try {
        fluxo = await navigator.mediaDevices.getUserMedia({ video: { width: 640, height: 480 }, audio: false });
        video.srcObject = fluxo; video.hidden = false; img.hidden = true; await video.play();
        abrir.hidden = true; refazer.hidden = true; tirar.hidden = false;
      } catch (e) { aviso.textContent = 'Não foi possível abrir a câmera (permita o acesso à câmera para este site).'; }
    }
    abrir.addEventListener('click', ligar);
    refazer.addEventListener('click', function () { campo.value = ''; ligar(); });
    tirar.addEventListener('click', function () {
      var largura = 320, altura = Math.round(largura * (video.videoHeight || 480) / (video.videoWidth || 640));
      canvas.width = largura; canvas.height = altura;
      canvas.getContext('2d').drawImage(video, 0, 0, largura, altura);
      var dados = canvas.toDataURL('image/jpeg', 0.75);
      campo.value = dados.replace(/^data:image\/jpeg;base64,/, '');
      img.src = dados; img.hidden = false; video.hidden = true; parar();
      tirar.hidden = true; refazer.hidden = false;
    });
    window.addEventListener('pagehide', parar);
  });
})();
</script>
@endonce
