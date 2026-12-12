package br.com.alumbra.oee.perfil

import android.Manifest
import android.net.Uri
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.automirrored.filled.ExitToApp
import androidx.compose.material.icons.filled.Lock
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import br.com.alumbra.oee.BuildConfig
import br.com.alumbra.oee.R
import br.com.alumbra.oee.api.ErroApi
import br.com.alumbra.oee.inicio.AvatarPessoa
import br.com.alumbra.oee.inicio.FonteImagens
import br.com.alumbra.oee.inicio.RepositorioInicio
import br.com.alumbra.oee.inicio.horaLocal
import br.com.alumbra.oee.os.MidiaSs
import br.com.alumbra.oee.os.precisaPermissaoCamera
import br.com.alumbra.oee.sessao.UsuarioApp
import br.com.alumbra.oee.ui.Aviso
import br.com.alumbra.oee.ui.BotaoPrincipal
import br.com.alumbra.oee.ui.Cartao
import br.com.alumbra.oee.ui.CoresOee
import br.com.alumbra.oee.ui.FundoHeroi
import br.com.alumbra.oee.ui.Situacao
import br.com.alumbra.oee.ui.TituloSecao
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import org.json.JSONObject

/** Campos do perfil que a pessoa ajusta (os mesmos do "Meu perfil" do portal). */
data class CamposPerfil(val cargo: String, val setor: String, val celular: String, val emailContato: String) {
    companion object {
        fun de(u: UsuarioApp) = CamposPerfil(u.cargo.orEmpty(), u.setor.orEmpty(), u.celular.orEmpty(), u.emailContato.orEmpty())
    }
}

/**
 * Meu perfil no app (0.27.0+): foto (câmera ou galeria → recorte com zoom → portal + Microsoft Entra ID), dados de
 * contato, horário liberado do app e os perfis de acesso. O "Sair" mora aqui.
 */
@Composable
fun TelaPerfil(
    usuario: UsuarioApp,
    repositorio: RepositorioInicio,
    aoVoltar: () -> Unit,
    aoSair: () -> Unit,
    aoUsuarioAtualizado: (JSONObject) -> Unit,
    aoPerderAcesso: (String) -> Unit,
) {
    val ctx = LocalContext.current
    val escopo = rememberCoroutineScope()
    var campos by remember(usuario.id) { mutableStateOf(CamposPerfil.de(usuario)) }
    var salvando by remember { mutableStateOf(false) }
    var enviandoFoto by remember { mutableStateOf(false) }
    var lendoFoto by remember { mutableStateOf(false) }
    var recortando by remember { mutableStateOf<ImageBitmap?>(null) }
    var retorno by remember { mutableStateOf<Pair<String, Situacao>?>(null) }
    var pendente by remember { mutableStateOf<java.io.File?>(null) }
    var depoisDaPermissao by remember { mutableStateOf<(() -> Unit)?>(null) }

    suspend fun <T> tentar(bloco: suspend () -> T): T? = try {
        bloco()
    } catch (e: ErroApi) {
        if (e.semAcesso) aoPerderAcesso(e.message ?: "") else retorno = (e.message ?: "Não foi possível salvar.") to Situacao.ERRO
        null
    }

    fun abrirRecorte(uri: Uri, apagarDepois: java.io.File? = null) {
        lendoFoto = true
        retorno = null
        escopo.launch {
            val lida = withContext(Dispatchers.IO) { runCatching { MidiaSs.lerFoto(ctx, uri, 1600) }.getOrNull() }
            apagarDepois?.delete()
            lendoFoto = false
            if (lida == null) retorno = "Não foi possível ler esta imagem. Escolha outra." to Situacao.ERRO
            else recortando = lida.asImageBitmap()
        }
    }

    val galeria = rememberLauncherForActivityResult(ActivityResultContracts.PickVisualMedia()) { uri -> uri?.let { abrirRecorte(it) } }
    val camera = rememberLauncherForActivityResult(ActivityResultContracts.TakePicture()) { ok ->
        val arquivo = pendente ?: return@rememberLauncherForActivityResult
        pendente = null
        if (ok) abrirRecorte(Uri.fromFile(arquivo), arquivo) else arquivo.delete()
    }
    val pedirCamera = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { ok ->
        if (ok) depoisDaPermissao?.invoke() else retorno = "Sem permissão para usar a câmera." to Situacao.ERRO
        depoisDaPermissao = null
    }
    fun tirarFoto() {
        val abrir = {
            val (arquivo, uri) = MidiaSs.novoArquivo(ctx, "jpg")
            pendente = arquivo
            runCatching { camera.launch(uri) }.onFailure { retorno = "Nenhum app de câmera encontrado." to Situacao.ERRO }
            Unit
        }
        if (precisaPermissaoCamera(ctx)) {
            depoisDaPermissao = abrir
            pedirCamera.launch(Manifest.permission.CAMERA)
        } else {
            abrir()
        }
    }

    val emRecorte = recortando
    if (emRecorte != null) {
        BackHandler(enabled = !enviandoFoto) { recortando = null }
        TelaRecorteFoto(
            imagemInicial = emRecorte,
            enviando = enviandoFoto,
            aoCancelar = { recortando = null },
            aoConfirmar = { jpeg ->
                enviandoFoto = true
                escopo.launch {
                    tentar { repositorio.salvarFoto(jpeg, usuario.id) }?.let { r ->
                        retorno = r.mensagem to (if (r.entra) Situacao.OK else Situacao.ALERTA)
                        tentar { repositorio.eu() }?.let(aoUsuarioAtualizado)
                    }
                    enviandoFoto = false
                    recortando = null
                }
            },
        )
        return
    }

    ConteudoPerfil(
        usuario = usuario,
        fonte = repositorio,
        campos = campos,
        aoMudarCampos = { campos = it },
        salvando = salvando,
        ocupadoComFoto = lendoFoto || enviandoFoto,
        retorno = retorno,
        aoVoltar = aoVoltar,
        aoTirarFoto = ::tirarFoto,
        aoEscolherFoto = { galeria.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly)) },
        aoSalvar = {
            salvando = true
            retorno = null
            escopo.launch {
                tentar { repositorio.salvarPerfil(campos.setor, campos.cargo, campos.celular, campos.emailContato) }?.let { msg ->
                    retorno = msg to Situacao.OK
                    tentar { repositorio.eu() }?.let(aoUsuarioAtualizado)
                }
                salvando = false
            }
        },
        aoSair = aoSair,
    )
}

/** O conteúdo da tela (sem rede), separado para as capturas dos testes. */
@OptIn(ExperimentalLayoutApi::class)
@Composable
fun ConteudoPerfil(
    usuario: UsuarioApp,
    fonte: FonteImagens?,
    campos: CamposPerfil,
    aoMudarCampos: (CamposPerfil) -> Unit,
    salvando: Boolean,
    ocupadoComFoto: Boolean,
    retorno: Pair<String, Situacao>?,
    aoVoltar: () -> Unit,
    aoTirarFoto: () -> Unit,
    aoEscolherFoto: () -> Unit,
    aoSalvar: () -> Unit,
    aoSair: () -> Unit,
) {
    val c = CoresOee.atual
    var confirmarSaida by remember { mutableStateOf(false) }
    var escolherFoto by remember { mutableStateOf(false) }
    val alterado = campos != CamposPerfil.de(usuario)

    Column(Modifier.fillMaxSize().background(MaterialTheme.colorScheme.background).verticalScroll(rememberScrollState())) {
        FundoHeroi {
            Column(Modifier.fillMaxWidth().statusBarsPadding().padding(bottom = 64.dp)) {
                Row(Modifier.padding(start = 4.dp, end = 12.dp, top = 6.dp), verticalAlignment = Alignment.CenterVertically) {
                    IconButton(onClick = aoVoltar) { Icon(Icons.AutoMirrored.Filled.ArrowBack, "Voltar", tint = c.heroiTexto) }
                    Text("Meu perfil", style = MaterialTheme.typography.titleLarge, color = c.heroiTexto, modifier = Modifier.weight(1f))
                }
            }
        }
        // Foto sobre a faixa verde, com o botão da câmera.
        Box(Modifier.fillMaxWidth().offset(y = (-58).dp), contentAlignment = Alignment.TopCenter) {
            Box {
                AvatarPessoa(
                    usuario.nome,
                    if (usuario.temFoto) RepositorioInicio.chaveFoto(usuario.id, usuario.fotoVersao) else null,
                    fonte,
                    116.dp,
                    Modifier.clickable(enabled = !ocupadoComFoto) { escolherFoto = true },
                    contorno = MaterialTheme.colorScheme.surface,
                )
                Box(
                    Modifier.align(Alignment.BottomEnd).size(38.dp).clip(CircleShape).background(MaterialTheme.colorScheme.primary)
                        .clickable(enabled = !ocupadoComFoto) { escolherFoto = true },
                    contentAlignment = Alignment.Center,
                ) {
                    if (ocupadoComFoto) {
                        androidx.compose.material3.CircularProgressIndicator(Modifier.size(18.dp), strokeWidth = 2.dp, color = MaterialTheme.colorScheme.onPrimary)
                    } else {
                        Icon(painterResource(R.drawable.ic_camera), "Trocar foto", Modifier.size(20.dp), tint = MaterialTheme.colorScheme.onPrimary)
                    }
                }
            }
        }
        Column(
            Modifier.offset(y = (-46).dp).padding(horizontal = 16.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            Text(usuario.nome, style = MaterialTheme.typography.headlineSmall, textAlign = TextAlign.Center)
            val funcao = listOfNotNull(usuario.cargo, usuario.setor ?: usuario.departamento).joinToString(" · ")
            if (funcao.isNotBlank()) {
                Text(funcao, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant, textAlign = TextAlign.Center)
            }
            Text(usuario.email, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.primary)

            if (retorno != null) Aviso(retorno.first, retorno.second)

            usuario.horarioAcesso?.let { h ->
                Cartao(preenchimento = androidx.compose.foundation.layout.PaddingValues(16.dp)) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        br.com.alumbra.oee.ui.IconeRedondo(vetor = Icons.Filled.Lock, situacao = if (h.permitido) Situacao.OK else Situacao.ERRO, tamanho = 40.dp)
                        Spacer(Modifier.width(12.dp))
                        Column(Modifier.weight(1f)) {
                            Text(
                                h.ate?.let { "App liberado até ${horaLocal(it)}" } ?: "Horário do aplicativo",
                                style = MaterialTheme.typography.titleSmall,
                            )
                            Text(
                                h.mensagem ?: "Operadores e mantenedores usam o app no horário do turno, com 2 h de tolerância.",
                                style = MaterialTheme.typography.bodyMedium,
                                color = MaterialTheme.colorScheme.onSurfaceVariant,
                            )
                        }
                    }
                }
            }

            Cartao {
                TituloSecao("Dados do cadastro", Modifier.padding(start = 0.dp, top = 0.dp))
                LinhaDado("Matrícula", usuario.matricula)
                LinhaDado("Departamento", usuario.departamento)
                LinhaDado("E-mail corporativo", usuario.email)
                Spacer(Modifier.height(4.dp))
                Text(
                    "Estes dados vêm do Microsoft 365: o RH ajusta por lá.",
                    style = MaterialTheme.typography.labelSmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
            }

            Cartao {
                TituloSecao("Contato e função", Modifier.padding(start = 0.dp, top = 0.dp))
                Spacer(Modifier.height(6.dp))
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    OutlinedTextField(campos.cargo, { aoMudarCampos(campos.copy(cargo = it.take(120))) }, label = { Text("Cargo") },
                        singleLine = true, modifier = Modifier.fillMaxWidth())
                    OutlinedTextField(campos.setor, { aoMudarCampos(campos.copy(setor = it.take(120))) }, label = { Text("Setor") },
                        singleLine = true, modifier = Modifier.fillMaxWidth())
                    OutlinedTextField(campos.celular, { aoMudarCampos(campos.copy(celular = it.take(40))) }, label = { Text("Celular") },
                        placeholder = { Text("(11) 99999-9999") }, singleLine = true, modifier = Modifier.fillMaxWidth(),
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone))
                    OutlinedTextField(campos.emailContato, { aoMudarCampos(campos.copy(emailContato = it.take(320))) },
                        label = { Text("E-mail de contato") }, singleLine = true, modifier = Modifier.fillMaxWidth(),
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email))
                    BotaoPrincipal("Salvar alterações", aoSalvar, habilitado = alterado, carregando = salvando)
                }
            }

            if (usuario.perfis.isNotEmpty()) {
                Cartao {
                    TituloSecao("Perfis de acesso", Modifier.padding(start = 0.dp, top = 0.dp))
                    Spacer(Modifier.height(8.dp))
                    FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        usuario.perfis.forEach { p ->
                            Text(
                                p,
                                style = MaterialTheme.typography.labelMedium,
                                color = MaterialTheme.colorScheme.onPrimaryContainer,
                                modifier = Modifier.clip(CircleShape).background(MaterialTheme.colorScheme.primaryContainer)
                                    .padding(horizontal = 12.dp, vertical = 6.dp),
                            )
                        }
                    }
                }
            }

            OutlinedButton(
                onClick = { confirmarSaida = true },
                modifier = Modifier.fillMaxWidth().height(52.dp),
                shape = MaterialTheme.shapes.medium,
            ) {
                Icon(Icons.AutoMirrored.Filled.ExitToApp, null, Modifier.size(20.dp))
                Spacer(Modifier.width(8.dp))
                Text("Sair e trocar de usuário")
            }
            Text(
                "OEE Alumbra ${BuildConfig.VERSION_NAME} · build ${BuildConfig.VERSION_CODE}",
                style = MaterialTheme.typography.labelSmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
                modifier = Modifier.fillMaxWidth().navigationBarsPadding(),
                textAlign = TextAlign.Center,
            )
        }
    }

    if (escolherFoto) {
        AlertDialog(
            onDismissRequest = { escolherFoto = false },
            icon = { Icon(painterResource(R.drawable.ic_camera), null) },
            title = { Text("Trocar a foto") },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Text(
                        "A foto nova aparece no portal, no aplicativo e no Microsoft 365 (Teams e Outlook). Depois de escolher, " +
                            "ajuste o enquadramento com o zoom.",
                        style = MaterialTheme.typography.bodyMedium,
                    )
                    HorizontalDivider()
                    OpcaoFoto(R.drawable.ic_camera, "Tirar foto agora") { escolherFoto = false; aoTirarFoto() }
                    OpcaoFoto(R.drawable.ic_galeria, "Escolher da galeria") { escolherFoto = false; aoEscolherFoto() }
                }
            },
            confirmButton = {},
            dismissButton = { TextButton(onClick = { escolherFoto = false }) { Text("Cancelar") } },
        )
    }
    if (confirmarSaida) {
        AlertDialog(
            onDismissRequest = { confirmarSaida = false },
            icon = { Icon(Icons.AutoMirrored.Filled.ExitToApp, null) },
            title = { Text("Sair do aplicativo?") },
            text = { Text("Para entrar de novo será preciso fazer o login com a sua conta Microsoft.") },
            confirmButton = { TextButton(onClick = { confirmarSaida = false; aoSair() }) { Text("Sair") } },
            dismissButton = { TextButton(onClick = { confirmarSaida = false }) { Text("Cancelar") } },
        )
    }
}

@Composable
private fun OpcaoFoto(icone: Int, texto: String, aoTocar: () -> Unit) {
    Row(
        Modifier.fillMaxWidth().clip(MaterialTheme.shapes.small).clickable(onClick = aoTocar).padding(vertical = 12.dp, horizontal = 4.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Icon(painterResource(icone), null, Modifier.size(22.dp), tint = MaterialTheme.colorScheme.primary)
        Spacer(Modifier.width(14.dp))
        Text(texto, style = MaterialTheme.typography.bodyLarge)
    }
}

@Composable
private fun LinhaDado(rotulo: String, valor: String?) {
    Row(Modifier.fillMaxWidth().padding(vertical = 6.dp)) {
        Text(rotulo, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.weight(1f))
        Text(valor?.takeIf { it.isNotBlank() } ?: "—", style = MaterialTheme.typography.bodyMedium, textAlign = TextAlign.End)
    }
}
