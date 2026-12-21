package br.com.alumbra.oee.os

import android.Manifest
import android.content.Context
import android.content.pm.PackageManager
import android.net.Uri
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.material3.Surface
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Add
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.PlayArrow
import androidx.compose.material.icons.filled.Warning
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.DatePicker
import androidx.compose.material3.DatePickerDialog
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.SelectableDates
import androidx.compose.material3.TextButton
import androidx.compose.material3.rememberDatePickerState
import androidx.compose.material3.Icon
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Switch
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.produceState
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.core.content.ContextCompat
import br.com.alumbra.oee.api.ErroApi
import br.com.alumbra.oee.ui.Aviso
import br.com.alumbra.oee.ui.BarraTopo
import br.com.alumbra.oee.ui.BotaoPrincipal
import br.com.alumbra.oee.ui.Cartao
import br.com.alumbra.oee.ui.CoresOee
import br.com.alumbra.oee.ui.Situacao
import kotlinx.coroutines.launch
import java.io.File
import java.time.Instant
import java.time.LocalDate
import java.time.ZoneOffset

/**
 * Abrir uma Solicitação de Serviço (SS) no app: o MESMO formulário do portal, otimizado para o celular (regras em
 * [EstadoAbrirSs]); todo campo de lista é um combo com busca; solicitante com foto; fotos e vídeos compactados no
 * celular ([MidiaSs]) e enviados junto, que viram interação da OS quando a SS é aprovada.
 */
@Composable
fun TelaAbrirSs(repositorio: RepositorioOs, aoVoltar: () -> Unit, aoEnviada: (String) -> Unit, aoPerderAcesso: (String) -> Unit) {
    val ctx = LocalContext.current
    val escopo = rememberCoroutineScope()
    var estado by remember { mutableStateOf<EstadoAbrirSs?>(null) }
    var erro by remember { mutableStateOf<String?>(null) }
    var enviando by remember { mutableStateOf(false) }
    var progresso by remember { mutableStateOf<Float?>(null) }
    var processando by remember { mutableStateOf<String?>(null) }
    var pendente by remember { mutableStateOf<Pair<File, Boolean>?>(null) } // arquivo da câmera + é vídeo
    var depoisDaPermissao by remember { mutableStateOf<(() -> Unit)?>(null) }

    LaunchedEffect(Unit) {
        MidiaSs.limpar(ctx)
        try {
            estado = EstadoAbrirSs(repositorio.formulario())
        } catch (e: ErroApi) {
            if (e.semAcesso) aoPerderAcesso(e.message ?: "") else erro = e.message
        }
    }
    DisposableEffect(Unit) { onDispose { MidiaSs.limpar(ctx) } }

    fun acrescentar(lote: suspend () -> List<AnexoSs?>, aviso: String) {
        escopo.launch {
            processando = aviso
            val novos = lote().filterNotNull()
            val e = estado ?: return@launch
            val cabem = (e.form.maxAnexos - e.anexos.size).coerceAtLeast(0)
            e.anexos.addAll(novos.take(cabem))
            novos.drop(cabem).forEach { it.arquivo.delete() }
            erro = when {
                novos.size > cabem -> "Até ${e.form.maxAnexos} fotos ou vídeos por solicitação."
                novos.isEmpty() -> "Não foi possível ler o arquivo."
                else -> null
            }
            processando = null
        }
    }

    val tirarFoto = rememberLauncherForActivityResult(ActivityResultContracts.TakePicture()) { ok ->
        val (arquivo, _) = pendente ?: return@rememberLauncherForActivityResult
        pendente = null
        if (ok) acrescentar({ listOf(MidiaSs.foto(ctx, Uri.fromFile(arquivo)).also { arquivo.delete() }) }, "Preparando a foto…")
        else arquivo.delete()
    }
    val gravarVideo = rememberLauncherForActivityResult(GravarVideo()) { ok ->
        val (arquivo, _) = pendente ?: return@rememberLauncherForActivityResult
        pendente = null
        if (ok && arquivo.length() > 0) acrescentar({ listOf(MidiaSs.video(ctx, Uri.fromFile(arquivo))) }, "Compactando o vídeo…")
        else arquivo.delete()
    }
    val galeria = rememberLauncherForActivityResult(ActivityResultContracts.PickMultipleVisualMedia(8)) { uris ->
        if (uris.isNotEmpty()) {
            acrescentar({
                uris.map { u ->
                    if (ctx.contentResolver.getType(u)?.startsWith("video/") == true) MidiaSs.video(ctx, u) else MidiaSs.foto(ctx, u)
                }
            }, if (uris.size > 1) "Preparando ${uris.size} arquivos…" else "Preparando o arquivo…")
        }
    }
    val pedirCamera = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { ok ->
        if (ok) depoisDaPermissao?.invoke() else erro = "Sem permissão para usar a câmera."
        depoisDaPermissao = null
    }
    fun comCamera(acao: () -> Unit) {
        if (precisaPermissaoCamera(ctx)) {
            depoisDaPermissao = acao
            pedirCamera.launch(Manifest.permission.CAMERA)
        } else acao()
    }

    Column(Modifier.fillMaxSize().background(MaterialTheme.colorScheme.background)) {
        BarraTopo("Abrir solicitação (SS)", "Vai para a manutenção analisar", aoVoltar)
        val e = estado
        if (e == null) {
            Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                if (erro != null) Aviso(erro!!, Situacao.ERRO, Modifier.padding(16.dp)) else CircularProgressIndicator()
            }
            return
        }
        ConteudoAbrirSs(
            e,
            erro = erro,
            enviando = enviando,
            progresso = progresso,
            processando = processando,
            fotoDe = { repositorio.foto(it) },
            buscarSolicitantes = { termo -> repositorio.solicitantes(e.unidade ?: "", termo) },
            aoTirarFoto = {
                comCamera {
                    val (arquivo, uri) = MidiaSs.novoArquivo(ctx, "jpg")
                    pendente = arquivo to false
                    runCatching { tirarFoto.launch(uri) }.onFailure { erro = "Nenhum app de câmera encontrado." }
                }
            },
            aoGravarVideo = {
                comCamera {
                    val (arquivo, uri) = MidiaSs.novoArquivo(ctx, "mp4")
                    pendente = arquivo to true
                    runCatching { gravarVideo.launch(uri) }.onFailure { erro = "Nenhum app de câmera encontrado." }
                }
            },
            aoGaleria = {
                galeria.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageAndVideo))
            },
            aoEnviar = {
                e.mostrarFaltas = true
                if (e.faltas().isEmpty()) {
                    escopo.launch {
                        enviando = true
                        erro = null
                        progresso = if (e.anexos.isEmpty()) null else 0f
                        try {
                            val msg = repositorio.abrirSs(e.campos(), e.anexos.toList()) { feitos, total ->
                                progresso = if (total > 0) feitos.toFloat() / total else null
                            }
                            MidiaSs.limpar(ctx)
                            aoEnviada(msg)
                        } catch (x: ErroApi) {
                            if (x.semAcesso) aoPerderAcesso(x.message ?: "") else erro = x.message
                        } finally {
                            enviando = false
                            progresso = null
                        }
                    }
                }
            },
        )
    }
}

/** A câmera só precisa de permissão se ela estiver declarada no app (alguma biblioteca pode declará-la). */
internal fun precisaPermissaoCamera(ctx: Context): Boolean {
    val declarada = runCatching {
        ctx.packageManager.getPackageInfo(ctx.packageName, PackageManager.GET_PERMISSIONS).requestedPermissions
            ?.contains(Manifest.permission.CAMERA) == true
    }.getOrDefault(false)
    return declarada && ContextCompat.checkSelfPermission(ctx, Manifest.permission.CAMERA) != PackageManager.PERMISSION_GRANTED
}

/** O formulário (sem rede: recebe o estado e as ações), separado para as capturas de tela dos testes. */
@OptIn(ExperimentalLayoutApi::class)
@Composable
fun ConteudoAbrirSs(
    e: EstadoAbrirSs,
    erro: String?,
    enviando: Boolean,
    progresso: Float?,
    processando: String?,
    fotoDe: (suspend (Int) -> ByteArray?)?,
    buscarSolicitantes: suspend (String) -> List<PessoaApp>,
    aoTirarFoto: () -> Unit,
    aoGravarVideo: () -> Unit,
    aoGaleria: () -> Unit,
    aoEnviar: () -> Unit,
    /** Revisão pelo aprovador ("Avaliar SS"): o solicitante não muda (como no portal). */
    solicitanteFixo: Boolean = false,
    /** No lugar da etapa de fotos/vídeos (a revisão mostra os da SS, sem acrescentar). */
    secaoAnexos: (@Composable () -> Unit)? = null,
    /** No lugar do botão "Enviar solicitação". */
    rodape: (@Composable () -> Unit)? = null,
    /** Antes da etapa 1 (dados da SS na revisão). */
    cabecalho: (@Composable () -> Unit)? = null,
) {
    val f = e.form
    var aberto by remember { mutableStateOf<String?>(null) }
    val faltas = if (e.mostrarFaltas) e.faltas() else emptyMap()

    Column(
        Modifier.verticalScroll(rememberScrollState()).imePadding().navigationBarsPadding().padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(14.dp),
    ) {
        if (!f.podeSolicitar) {
            Aviso("Para abrir SS você precisa do perfil Solicitante no portal.", Situacao.ALERTA)
            return@Column
        }
        cabecalho?.invoke()

        Etapa(1, "Quem pede e para quem") {
            val s = e.solicitante
            // Trocar o solicitante: só nas unidades em que o login tem cadastro de mantenedor ativo (regra do portal).
            val trava = solicitanteFixo || !e.podeTrocarSolicitante
            CampoEscolha(
                "Solicitante", s?.nome, { if (!trava) aberto = "solicitante" }, obrigatorio = true, erro = faltas["solicitante"],
                travado = trava,
                detalhe = listOfNotNull(s?.setor, if (s?.id == f.solicitante?.id) "você" else null).joinToString(" · ").ifBlank { null },
                inicio = s?.let { { Avatar(it, fotoDe, 40.dp) } },
            )
            if (f.unidades.size > 1) {
                CampoEscolha("Unidade", f.unidades.firstOrNull { it.valor == e.unidade }?.rotulo, { aberto = "unidade" },
                    obrigatorio = true, erro = faltas["unidade"], vazio = "Escolha a unidade")
            } else if (e.unidade != null) {
                // Uma unidade só: aparece mesmo assim (na avaliação, mostra para quem a SS vai).
                Info("Unidade", f.unidades.firstOrNull { it.valor == e.unidade }?.rotulo ?: e.unidade)
            }
            if (e.unidade != null && e.areas.size != 1) {
                CampoEscolha("Área executante (quem vai fazer)", e.area?.nome, { aberto = "area" }, obrigatorio = true,
                    erro = faltas["area"], vazio = if (e.areas.isEmpty()) "Nenhuma área nesta unidade" else "Escolha a área")
            } else if (e.area != null) {
                Info("Área executante", e.area!!.nome)
            }
        }

        Etapa(2, "Onde") {
            // "O chamado é para:" (0.27.0, a mesma regra do portal): campo próprio, com realce, obrigatório; os campos de
            // baixo mudam com a escolha. "Serviço geral" = só local + centro de custo.
            if (e.tiposRecurso.size > 1 || (e.tiposRecurso.isNotEmpty() && f.chamadoPara != null)) {
                Surface(
                    shape = RoundedCornerShape(12.dp),
                    color = MaterialTheme.colorScheme.primaryContainer.copy(alpha = 0.35f),
                    border = BorderStroke(2.dp, MaterialTheme.colorScheme.primary),
                ) {
                    Column(Modifier.padding(horizontal = 10.dp, vertical = 8.dp)) {
                        // Uma opção só (Ferramentaria = Ferramenta / molde): já escolhida e travada, como no portal.
                        CampoEscolha("O chamado é para:", e.tipoRecurso?.rotulo, { aberto = "tipo_recurso" }, obrigatorio = true,
                            erro = faltas["tipo_recurso"], vazio = "Escolha", travado = e.recursoTravado,
                            detalhe = if (e.recursoTravado) "Fixo nesta unidade." else null)
                    }
                }
            }
            val r = e.recurso
            if (e.temCampoRecurso) {
                val maquina = e.tipoRecurso == TipoRecurso.MAQUINA
                CampoEscolha(
                    if (maquina) "Máquina" else e.tipoRecurso!!.rotulo, r?.let { "${it.codigo} — ${it.nome}" }, { aberto = "recurso" },
                    obrigatorio = !maquina, erro = faltas["recurso"], detalhe = r?.detalhe,
                    vazio = if (maquina) (if (f.chamadoPara != null) "Sem máquina (só o componente)" else "Sem máquina (serviço geral)") else "Escolha",
                )
            }
            // Máquina de outra unidade/área (ex.: SS automática do IoT): fica, só com aviso (a mesma regra do portal).
            e.avisoMaquina?.let { Aviso(it, Situacao.ALERTA) }
            if (e.tipoRecurso == TipoRecurso.MAQUINA && e.componentes.isNotEmpty()) {
                val c = e.componente
                CampoEscolha("Componente", c?.let { "${it.codigo} — ${it.nome}" }, { aberto = "componente" },
                    detalhe = c?.detalhe?.let { "Hoje: $it" }, vazio = "Sem componente")
            }
            // Local (sala, banheiro…): sozinho ou junto do recurso escolhido acima.
            if (e.unidade != null && (e.locais.isNotEmpty() || e.local != null)) {
                val l = e.local
                CampoEscolha("Local (opcional)", l?.let { "${it.codigo} — ${it.nome}" }, { aberto = "local" },
                    detalhe = l?.detalhe ?: "Não é obrigatório: preencha só se o serviço for num lugar específico.",
                    vazio = "Sem local específico")
            }
            val travado = e.ccTravado != null
            CampoEscolha(
                "Centro de custo", e.rotuloCc, { aberto = "cc" }, obrigatorio = true, erro = faltas["centro_custo"], travado = travado,
                detalhe = when {
                    travado -> "Vem do cadastro da máquina."
                    e.ccEfetivo != null && e.ccEfetivo == e.solicitante?.centroCusto -> "Do cadastro do solicitante."
                    else -> null
                },
                vazio = "Buscar por código ou nome",
            )
        }

        Etapa(3, "O que precisa") {
            OutlinedTextField(
                e.titulo, { e.titulo = it.take(120) }, label = { Text("Título resumido *") }, singleLine = true,
                isError = faltas["titulo"] != null, supportingText = faltas["titulo"]?.let { { Text(it) } },
                placeholder = { Text("Ex.: Vazamento de óleo no cilindro") }, modifier = Modifier.fillMaxWidth(),
            )
            // Só depois da unidade e só as dela (com as da máquina e do local primeiro) — a mesma regra do portal.
            val sugestoes = e.sugestoes
            if (sugestoes.isNotEmpty()) {
                Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    sugestoes.forEach { s -> Chip(s, e.titulo == s) { e.titulo = s.take(120) } }
                }
            }
            Text("Tipo", style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.onSurfaceVariant)
            FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                // Só os da unidade (Ferramentaria = Corretiva, Troca de formação, Andamento) e o que a SS já é.
                (e.tipos + f.tipos.filter { it.valor == e.tipo && e.tipos.none { t -> t.valor == e.tipo } }).forEach { t ->
                    Chip(t.rotulo, e.tipo == t.valor) { e.tipo = t.valor }
                }
            }
            Text("Prioridade", style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.onSurfaceVariant)
            FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                f.prioridades.forEach { p -> Chip(p.rotulo, e.prioridade == p.valor) { e.prioridade = p.valor } }
            }
            Alerta("Máquina parada", "O problema parou a máquina ou o equipamento.", e.maquinaParada) { e.maquinaParada = it }
            if (!e.semRisco) {
                Alerta("Oferece risco à integridade", "Risco para pessoas, para o meio ambiente ou de dano ao equipamento.", e.riscoIntegridade) {
                    e.riscoIntegridade = it
                }
            }
        }

        Etapa(4, "Conte o problema ou o serviço") {
            OutlinedTextField(
                e.descricao, { e.descricao = it.take(2000) }, label = { Text("Descrição *") }, minLines = 4,
                isError = faltas["descricao"] != null, supportingText = faltas["descricao"]?.let { { Text(it) } },
                placeholder = { Text("O que está acontecendo, desde quando, o que já foi feito…") }, modifier = Modifier.fillMaxWidth(),
            )
        }

        // Prazo de entrega (Ferramentaria, opcional, nunca no passado): as fotos passam a ser o passo 6, como no portal.
        if (e.temPrazo) {
            Etapa(5, "Qual o prazo para entrega? (opcional)") {
                Text("(Se basear na quantidade de dias de estoque)", style = MaterialTheme.typography.bodyMedium,
                    color = MaterialTheme.colorScheme.onSurfaceVariant)
                CampoEscolha("Prazo de entrega", e.prazoEntrega?.let(::dataBr), { aberto = "prazo" }, erro = faltas["prazo_entrega"],
                    vazio = "Sem prazo (toque para escolher a data)")
                if (e.prazoEntrega != null) {
                    OutlinedButton(onClick = { e.escolherPrazo(null) }) { Text("Tirar o prazo") }
                }
            }
        }

        if (secaoAnexos != null) secaoAnexos() else Etapa(if (e.temPrazo) 6 else 5, "Fotos e vídeos (opcional)") {
            Text(
                "Até ${f.maxAnexos} arquivos, ${tamanhoLegivel(f.maxBytesAnexos)} no total. Fotos e vídeos são compactados no celular.",
                style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant,
            )
            val cabeMais = e.anexos.size < f.maxAnexos && processando == null && !enviando
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                BotaoMidia("Foto", Modifier.weight(1f), cabeMais, aoTirarFoto)
                BotaoMidia("Vídeo", Modifier.weight(1f), cabeMais, aoGravarVideo)
                BotaoMidia("Galeria", Modifier.weight(1f), cabeMais, aoGaleria)
            }
            if (processando != null) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    CircularProgressIndicator(Modifier.size(18.dp), strokeWidth = 2.dp)
                    Spacer(Modifier.width(10.dp))
                    Text(processando, style = MaterialTheme.typography.bodyMedium)
                }
            }
            if (e.anexos.isNotEmpty()) {
                FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    e.anexos.forEach { a -> Miniatura(a, !enviando) { e.anexos.remove(a); a.arquivo.delete() } }
                }
                Text("${e.anexos.size} arquivo(s) · ${tamanhoLegivel(e.bytesAnexos)} de ${tamanhoLegivel(f.maxBytesAnexos)}",
                    style = MaterialTheme.typography.bodyMedium,
                    color = if (faltas["anexos"] != null) CoresOee.atual.erro else MaterialTheme.colorScheme.onSurfaceVariant)
            }
            faltas["anexos"]?.let { Text(it, color = CoresOee.atual.erro, style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.SemiBold) }
        }

        if (faltas.isNotEmpty()) {
            Aviso(if (faltas.size == 1) "Falta 1 campo: veja o aviso em vermelho." else "Faltam ${faltas.size} campos: veja os avisos em vermelho.", Situacao.ERRO)
        }
        if (erro != null) Aviso(erro, Situacao.ERRO)
        if (enviando && progresso != null) {
            Text("Enviando… ${(progresso * 100).toInt()}%", style = MaterialTheme.typography.bodyMedium)
            LinearProgressIndicator(progress = { progresso }, modifier = Modifier.fillMaxWidth())
        }
        if (rodape != null) rodape() else BotaoPrincipal("Enviar solicitação", aoEnviar, carregando = enviando, habilitado = processando == null)
        Spacer(Modifier.height(8.dp))
    }

    // Listas com busca (abrem em tela cheia).
    when (aberto) {
        "solicitante" -> SeletorBusca(
            "Solicitante", emptyList(), e.solicitante?.id?.toString(),
            aoEscolher = { it?.pessoa?.let(e::escolherSolicitante); aberto = null }, aoFechar = { aberto = null },
            dica = "Buscar por nome ou e-mail…",
            buscaRemota = { termo -> buscarSolicitantes(termo).map { p -> ItemBusca(p.id.toString(), p.nome, p.setor, p) } },
            fotoDe = fotoDe,
        )
        "unidade" -> SeletorBusca("Unidade", f.unidades.map { ItemBusca(it.valor, it.rotulo) }, e.unidade,
            aoEscolher = { e.escolherUnidade(it?.id); aberto = null }, aoFechar = { aberto = null }, dica = "Buscar unidade…")
        "area" -> SeletorBusca("Área executante", e.areas.map { ItemBusca(it.id.toString(), it.nome) }, e.area?.id?.toString(),
            aoEscolher = { i -> e.area = e.areas.firstOrNull { it.id.toString() == i?.id }; aberto = null }, aoFechar = { aberto = null },
            dica = "Buscar área…")
        "tipo_recurso" -> SeletorBusca(
            "O chamado é para:", e.tiposRecurso.map { ItemBusca(it.chave, it.rotulo) }, e.tipoRecurso?.chave,
            aoEscolher = { i -> e.escolherTipoRecurso(e.tiposRecurso.firstOrNull { it.chave == i?.id }); aberto = null },
            aoFechar = { aberto = null },
        )
        "recurso" -> SeletorBusca(
            if (e.tipoRecurso == TipoRecurso.MAQUINA) "Máquina" else e.tipoRecurso?.rotulo.orEmpty(),
            e.itensRecurso.map {
                val sub = it.detalhe ?: it.centroCusto?.let { cc -> "CC $cc" }
                ItemBusca(it.id.toString(), "${it.codigo} — ${it.nome}", sub, busca = listOfNotNull("${it.codigo} — ${it.nome}", sub, it.busca).joinToString(" "))
            },
            e.recurso?.id?.toString(),
            aoEscolher = { i -> e.escolherRecurso(e.itensRecurso.firstOrNull { it.id.toString() == i?.id }); aberto = null },
            aoFechar = { aberto = null },
            opcaoVazia = if (e.tipoRecurso == TipoRecurso.MAQUINA) (if (f.chamadoPara != null) "Sem máquina (só o componente)" else "Sem máquina (serviço geral)") else null,
        )
        "componente" -> SeletorBusca(
            "Componente",
            e.componentes.map { ItemBusca(it.id.toString(), "${it.codigo} — ${it.nome}", it.detalhe?.let { d -> "Hoje: $d" }) },
            e.componente?.id?.toString(),
            aoEscolher = { i -> e.escolherComponente(e.componentes.firstOrNull { it.id.toString() == i?.id }); aberto = null },
            aoFechar = { aberto = null },
            opcaoVazia = "Sem componente",
        )
        "local" -> SeletorBusca(
            "Local (opcional)",
            e.locais.map { ItemBusca(it.id.toString(), "${it.codigo} — ${it.nome}", it.detalhe) },
            e.local?.id?.toString(),
            aoEscolher = { i -> e.escolherLocal(e.locais.firstOrNull { it.id.toString() == i?.id }); aberto = null },
            aoFechar = { aberto = null },
            opcaoVazia = "Sem local específico",
        )
        "cc" -> SeletorBusca("Centro de custo", f.centrosCusto.map { ItemBusca(it.valor, it.rotulo) }, e.centroCusto,
            aoEscolher = { e.escolherCentroCusto(it?.id); aberto = null }, aoFechar = { aberto = null })
        "prazo" -> SeletorPrazo(e.prazoEntrega, f.hoje, aoFechar = { aberto = null }) { e.escolherPrazo(it); aberto = null }
    }
}

/** "20/12/2026" a partir de "2026-12-20". */
internal fun dataBr(iso: String): String = iso.split("-").takeIf { it.size == 3 }?.let { "${it[2]}/${it[1]}/${it[0]}" } ?: iso

/** Calendário do prazo de entrega: só de hoje em diante (o prazo que a SS já tinha continua aceito), como no portal. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun SeletorPrazo(atual: String?, hoje: String?, aoFechar: () -> Unit, aoEscolher: (String?) -> Unit) {
    val inicial = atual?.let { runCatching { LocalDate.parse(it).atStartOfDay(ZoneOffset.UTC).toInstant().toEpochMilli() }.getOrNull() }
    val minimo = (hoje?.let { runCatching { LocalDate.parse(it) }.getOrNull() } ?: LocalDate.now()).atStartOfDay(ZoneOffset.UTC).toInstant().toEpochMilli()
    val estado = rememberDatePickerState(
        initialSelectedDateMillis = inicial,
        selectableDates = object : SelectableDates {
            override fun isSelectableDate(utcTimeMillis: Long) = utcTimeMillis >= minimo || utcTimeMillis == inicial
        },
    )
    DatePickerDialog(
        onDismissRequest = aoFechar,
        confirmButton = {
            TextButton(onClick = {
                aoEscolher(estado.selectedDateMillis?.let { Instant.ofEpochMilli(it).atZone(ZoneOffset.UTC).toLocalDate().toString() })
            }) { Text("OK") }
        },
        dismissButton = { TextButton(onClick = aoFechar) { Text("Cancelar") } },
    ) { DatePicker(estado, title = { Text("Prazo de entrega", Modifier.padding(start = 24.dp, top = 16.dp)) }) }
}

@Composable
internal fun Etapa(numero: Int, titulo: String, conteudo: @Composable () -> Unit) {
    Cartao {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(28.dp).clip(CircleShape).background(MaterialTheme.colorScheme.primary), contentAlignment = Alignment.Center) {
                Text("$numero", color = MaterialTheme.colorScheme.onPrimary, style = MaterialTheme.typography.labelLarge)
            }
            Spacer(Modifier.width(10.dp))
            Text(titulo, style = MaterialTheme.typography.titleMedium)
        }
        Spacer(Modifier.height(14.dp))
        Column(verticalArrangement = Arrangement.spacedBy(12.dp)) { conteudo() }
    }
}

@Composable
internal fun Chip(texto: String, marcado: Boolean, aoTocar: () -> Unit) {
    Text(
        texto,
        style = MaterialTheme.typography.labelLarge,
        color = if (marcado) MaterialTheme.colorScheme.onPrimary else MaterialTheme.colorScheme.onSurface,
        modifier = Modifier
            .clip(MaterialTheme.shapes.medium)
            .background(if (marcado) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.surfaceVariant)
            .border(1.dp, if (marcado) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.outlineVariant, MaterialTheme.shapes.medium)
            .clickable(onClick = aoTocar)
            .heightIn(min = 44.dp)
            .padding(horizontal = 16.dp, vertical = 12.dp),
    )
}

/** Aviso de "máquina parada" / "risco à integridade": cartão com chave, destacado quando ligado (como no portal). */
@Composable
private fun Alerta(titulo: String, texto: String, ligado: Boolean, aoMudar: (Boolean) -> Unit) {
    val c = CoresOee.atual
    Row(
        Modifier
            .fillMaxWidth()
            .clip(MaterialTheme.shapes.medium)
            .background(if (ligado) c.erroSuave else MaterialTheme.colorScheme.surfaceVariant)
            .border(if (ligado) 2.dp else 1.dp, if (ligado) c.erro else MaterialTheme.colorScheme.outlineVariant, MaterialTheme.shapes.medium)
            .clickable { aoMudar(!ligado) }
            .padding(14.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Icon(Icons.Filled.Warning, null, tint = if (ligado) c.erro else MaterialTheme.colorScheme.onSurfaceVariant)
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f)) {
            Text(titulo, style = MaterialTheme.typography.titleMedium, color = if (ligado) c.erro else MaterialTheme.colorScheme.onSurface)
            Text(texto, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
        Switch(ligado, aoMudar)
    }
}

@Composable
internal fun BotaoMidia(texto: String, modifier: Modifier, habilitado: Boolean, aoTocar: () -> Unit) {
    // Ícone em cima e o texto numa linha só (antes quebrava no meio: "Fo / to"), com pouco recuo para caber em telas estreitas.
    OutlinedButton(aoTocar, modifier.heightIn(min = 60.dp), enabled = habilitado, shape = MaterialTheme.shapes.medium,
        contentPadding = PaddingValues(horizontal = 4.dp, vertical = 6.dp)) {
        Column(horizontalAlignment = Alignment.CenterHorizontally) {
            Icon(Icons.Filled.Add, null, Modifier.size(18.dp))
            Text(texto, maxLines = 1, softWrap = false, style = MaterialTheme.typography.labelLarge)
        }
    }
}

@Composable
private fun Miniatura(a: AnexoSs, podeTirar: Boolean, aoTirar: () -> Unit) {
    val imagem by produceState<android.graphics.Bitmap?>(null, a.arquivo) { value = MidiaSs.miniatura(a) }
    val segundos = remember(a.arquivo) { MidiaSs.segundos(a) }
    Box(Modifier.size(96.dp).clip(MaterialTheme.shapes.medium).background(MaterialTheme.colorScheme.surfaceVariant)) {
        imagem?.let { Image(it.asImageBitmap(), a.nome, contentScale = ContentScale.Crop, modifier = Modifier.fillMaxSize()) }
        if (a.video) {
            Row(
                Modifier.align(Alignment.BottomStart).padding(4.dp).clip(MaterialTheme.shapes.small)
                    .background(MaterialTheme.colorScheme.scrim.copy(alpha = .6f)).padding(horizontal = 4.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Icon(Icons.Filled.PlayArrow, null, Modifier.size(14.dp), tint = MaterialTheme.colorScheme.surface)
                Text(segundos?.let { "%d:%02d".format(it / 60, it % 60) } ?: "vídeo", style = MaterialTheme.typography.labelSmall,
                    color = MaterialTheme.colorScheme.surface)
            }
        }
        Text(tamanhoLegivel(a.tamanho), style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.surface,
            modifier = Modifier.align(Alignment.BottomEnd).padding(4.dp).clip(MaterialTheme.shapes.small)
                .background(MaterialTheme.colorScheme.scrim.copy(alpha = .6f)).padding(horizontal = 4.dp))
        if (podeTirar) {
            Box(
                Modifier.align(Alignment.TopEnd).padding(4.dp).size(28.dp).clip(CircleShape)
                    .background(MaterialTheme.colorScheme.scrim.copy(alpha = .6f)).clickable(onClick = aoTirar),
                contentAlignment = Alignment.Center,
            ) { Icon(Icons.Filled.Close, "Tirar", Modifier.size(18.dp), tint = MaterialTheme.colorScheme.surface) }
        }
    }
}
