package br.com.alumbra.oee.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ExitToApp
import androidx.compose.material.icons.filled.Add
import androidx.compose.material.icons.filled.Build
import androidx.compose.material.icons.filled.Check
import androidx.compose.material.icons.filled.Favorite
import androidx.compose.material.icons.filled.Lock
import androidx.compose.material.icons.filled.Person
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.FilterChip
import androidx.compose.material3.FilterChipDefaults
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import br.com.alumbra.oee.BuildConfig
import br.com.alumbra.oee.R
import br.com.alumbra.oee.inicio.AvatarPessoa
import br.com.alumbra.oee.inicio.BarraIndicador
import br.com.alumbra.oee.inicio.CabecalhoPainel
import br.com.alumbra.oee.inicio.CardapioInicio
import br.com.alumbra.oee.inicio.FonteImagens
import br.com.alumbra.oee.inicio.ImagemRemota
import br.com.alumbra.oee.inicio.ImagemTelaCheia
import br.com.alumbra.oee.inicio.Inicio
import br.com.alumbra.oee.inicio.MedidorAnel
import br.com.alumbra.oee.inicio.NumeroResumo
import br.com.alumbra.oee.inicio.OeeInicio
import br.com.alumbra.oee.inicio.OsInicio
import br.com.alumbra.oee.inicio.PostagemIntegra
import br.com.alumbra.oee.inicio.RepositorioInicio
import br.com.alumbra.oee.inicio.SeloInfo
import br.com.alumbra.oee.inicio.horaLocal
import br.com.alumbra.oee.inicio.inteiroTexto
import br.com.alumbra.oee.inicio.tempoRelativo
import br.com.alumbra.oee.sessao.UsuarioApp
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

/**
 * Início do app (0.27.0+): topo com a pessoa e a situação (rede, sincronização, horário liberado), acesso rápido às
 * funções e os painéis que o acesso dela libera (GET /api/app/inicio): OEE de hoje, ordens de serviço, últimas
 * postagens do Integra e o cardápio com o prato light. Sem rede, mostra os últimos painéis recebidos.
 */
@Composable
fun TelaPrincipal(
    usuario: UsuarioApp,
    ultimaSincronizacao: Long,
    horasOffline: Int,
    bloqueada: Boolean,
    sincronizando: Boolean,
    mensagem: String?,
    naRedeDaFabrica: Boolean,
    aoSincronizar: () -> Unit,
    aoSair: () -> Unit,
    aoAbrirFuncao: (String) -> Unit = {},
    pendenciasOs: Int = 0,
    itensAlerta: List<br.com.alumbra.oee.alertas.ItemAlerta>? = null,
    aoAjustarAlerta: (android.content.Intent) -> Unit = {},
    aoTestarAlerta: () -> Unit = {},
    /** Cartão "Atualização disponível" (versão nova publicada no portal), quando houver. */
    cartaoAtualizacao: (@Composable () -> Unit)? = null,
    agora: Long = System.currentTimeMillis(),
    inicio: Inicio? = null,
    carregandoInicio: Boolean = false,
    erroInicio: String? = null,
    fonte: FonteImagens? = null,
    aoAbrirPerfil: () -> Unit = {},
    aoAbrirPostagem: (PostagemIntegra) -> Unit = {},
    aoAbrirOs: (Int) -> Unit = {},
    aoPedirLight: (Int) -> Unit = {},
    aoCancelarLight: () -> Unit = {},
    enviandoLight: Boolean = false,
) {
    var confirmarSaida by remember { mutableStateOf(false) }

    Column(
        Modifier
            .fillMaxSize()
            .background(MaterialTheme.colorScheme.background)
            .verticalScroll(rememberScrollState()),
    ) {
        Cabecalho(usuario, agora, fonte, naRedeDaFabrica, ultimaSincronizacao, bloqueada, sincronizando, aoSincronizar, aoAbrirPerfil)

        Column(
            Modifier
                .offset(y = (-40).dp)
                .padding(horizontal = 16.dp),
            verticalArrangement = Arrangement.spacedBy(14.dp),
        ) {
            AcessoRapido(usuario, bloqueada, pendenciasOs, inicio?.os?.podeAbrirApp == true, aoAbrirFuncao, aoAbrirPerfil)

            if (bloqueada) {
                Aviso(
                    titulo = "Aplicativo bloqueado",
                    texto = "Passaram mais de $horasOffline h sem sincronizar. Conecte à rede ${BuildConfig.REDE_WIFI} e toque em atualizar (no topo).",
                    situacao = Situacao.ERRO,
                )
            }
            if (mensagem != null) Aviso(texto = mensagem, situacao = Situacao.ERRO)
            cartaoAtualizacao?.invoke()

            if (inicio == null) {
                if (carregandoInicio) {
                    Cartao {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            CircularProgressIndicator(Modifier.size(22.dp), strokeWidth = 2.dp)
                            Spacer(Modifier.width(12.dp))
                            Text("Carregando os painéis…", style = MaterialTheme.typography.bodyLarge)
                        }
                    }
                } else if (erroInicio != null) {
                    Aviso(titulo = "Painéis indisponíveis", texto = erroInicio, situacao = Situacao.ALERTA)
                }
            } else {
                if (erroInicio != null || !naRedeDaFabrica) {
                    Text(
                        "Mostrando os painéis de ${tempoRelativo(inicio.recebidoEm, agora)} (sem conexão com o portal).",
                        style = MaterialTheme.typography.labelMedium,
                        color = MaterialTheme.colorScheme.onSurfaceVariant,
                        modifier = Modifier.padding(horizontal = 4.dp),
                    )
                }
                inicio.oee?.let { PainelOee(it, agora) }
                inicio.os?.let { PainelOs(it, usuario.mantenedor, aoAbrirOs) { aoAbrirFuncao("ordens_servico") } }
                inicio.integra?.takeIf { it.isNotEmpty() }?.let { PainelIntegra(it, fonte, agora, aoAbrirPostagem) }
                inicio.cardapio?.let { PainelCardapio(it, fonte, enviandoLight, aoPedirLight, aoCancelarLight) }
            }

            if (itensAlerta != null) CartaoAlertas(itensAlerta, aoAjustarAlerta, aoTestarAlerta)

            Row(
                Modifier.fillMaxWidth().navigationBarsPadding().padding(top = 4.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Text(
                    "OEE Alumbra ${BuildConfig.VERSION_NAME} · build ${BuildConfig.VERSION_CODE}",
                    style = MaterialTheme.typography.labelSmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                    modifier = Modifier.weight(1f),
                )
                TextButton(onClick = { confirmarSaida = true }) {
                    Icon(Icons.AutoMirrored.Filled.ExitToApp, null, Modifier.size(16.dp))
                    Spacer(Modifier.width(6.dp))
                    Text("Sair", style = MaterialTheme.typography.labelLarge)
                }
            }
        }
    }

    if (confirmarSaida) {
        AlertDialog(
            onDismissRequest = { confirmarSaida = false },
            icon = { Icon(Icons.AutoMirrored.Filled.ExitToApp, null) },
            title = { Text("Sair do aplicativo?") },
            text = { Text("Para entrar de novo será preciso estar na rede ${BuildConfig.REDE_WIFI}.") },
            confirmButton = { TextButton(onClick = { confirmarSaida = false; aoSair() }) { Text("Sair") } },
            dismissButton = { TextButton(onClick = { confirmarSaida = false }) { Text("Cancelar") } },
        )
    }
}

/** Topo verde: marca, atualizar, foto (abre o perfil), saudação e a situação em pílulas. */
@OptIn(ExperimentalLayoutApi::class)
@Composable
private fun Cabecalho(
    usuario: UsuarioApp,
    agora: Long,
    fonte: FonteImagens?,
    naRedeDaFabrica: Boolean,
    ultima: Long,
    bloqueada: Boolean,
    sincronizando: Boolean,
    aoSincronizar: () -> Unit,
    aoAbrirPerfil: () -> Unit,
) {
    val c = CoresOee.atual
    FundoHeroi {
        Column(
            Modifier
                .fillMaxWidth()
                .statusBarsPadding()
                .padding(start = 20.dp, end = 12.dp, top = 10.dp, bottom = 58.dp),
        ) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                LogoAlumbra(32.dp)
                Spacer(Modifier.width(10.dp))
                Column(Modifier.weight(1f)) {
                    Text("Alumbra", style = MaterialTheme.typography.titleMedium, color = c.heroiTexto)
                    Text("OEE · Intranet", style = MaterialTheme.typography.labelSmall, color = c.heroiSuave)
                }
                IconButton(onClick = aoSincronizar, enabled = naRedeDaFabrica && !sincronizando) {
                    if (sincronizando) {
                        CircularProgressIndicator(Modifier.size(20.dp), strokeWidth = 2.dp, color = c.heroiTexto)
                    } else {
                        Icon(Icons.Filled.Refresh, "Atualizar", tint = if (naRedeDaFabrica) c.heroiTexto else c.heroiSuave)
                    }
                }
                AvatarPessoa(
                    usuario.nome,
                    if (usuario.temFoto) RepositorioInicio.chaveFoto(usuario.id, usuario.fotoVersao) else null,
                    fonte,
                    40.dp,
                    Modifier.clickable(onClick = aoAbrirPerfil),
                    contorno = c.heroiSuave,
                )
            }
            Spacer(Modifier.height(20.dp))
            Text("${saudacao(agora)},", style = MaterialTheme.typography.bodyLarge, color = c.heroiSuave)
            Text(
                usuario.primeiroNome, style = MaterialTheme.typography.headlineMedium, color = c.heroiTexto,
                maxLines = 1, overflow = TextOverflow.Ellipsis,
            )
            Text(
                listOfNotNull(dataPorExtenso(agora), usuario.cargo).joinToString(" · "),
                style = MaterialTheme.typography.bodyMedium, color = c.heroiSuave, maxLines = 1, overflow = TextOverflow.Ellipsis,
            )
            Spacer(Modifier.height(14.dp))
            FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                Pilula(
                    icone = if (naRedeDaFabrica) R.drawable.ic_wifi else R.drawable.ic_wifi_off,
                    texto = if (naRedeDaFabrica) BuildConfig.REDE_WIFI else "Fora da fábrica",
                    destaque = !naRedeDaFabrica,
                )
                Pilula(
                    vetor = if (bloqueada) Icons.Filled.Lock else Icons.Filled.Refresh,
                    texto = if (bloqueada) "Bloqueado" else if (ultima > 0) "Sincronizado ${tempoCurto(ultima, agora)}" else "Nunca sincronizado",
                    destaque = bloqueada || ultima == 0L,
                )
                usuario.horarioAcesso?.ate?.let { ate ->
                    Pilula(vetor = Icons.Filled.Lock, texto = "Liberado até ${horaLocal(ate)}", destaque = false)
                }
            }
        }
    }
}

/** Pílula translúcida do topo (rede, sincronização, horário). [destaque] = algo pede atenção. */
@Composable
private fun Pilula(texto: String, destaque: Boolean, icone: Int? = null, vetor: ImageVector? = null) {
    val c = CoresOee.atual
    Row(
        Modifier.clip(CircleShape)
            .background(if (destaque) c.alertaSuave else c.heroiTexto.copy(alpha = .16f))
            .padding(horizontal = 10.dp, vertical = 5.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        val cor = if (destaque) c.alerta else c.heroiTexto
        val mod = Modifier.size(14.dp)
        if (icone != null) Icon(painterResource(icone), null, mod, tint = cor)
        if (vetor != null) Icon(vetor, null, mod, tint = cor)
        Spacer(Modifier.width(6.dp))
        Text(texto, style = MaterialTheme.typography.labelMedium, color = cor, maxLines = 1)
    }
}

/** Atalhos das funções liberadas, em grade de dois. */
@Composable
private fun AcessoRapido(
    usuario: UsuarioApp,
    bloqueada: Boolean,
    pendenciasOs: Int,
    podeAbrirSs: Boolean,
    aoAbrirFuncao: (String) -> Unit,
    aoAbrirPerfil: () -> Unit,
) {
    data class Atalho(val titulo: String, val detalhe: String, val icone: Int?, val vetor: ImageVector?, val selo: String?, val habilitado: Boolean, val acao: () -> Unit)

    val atalhos = buildList {
        if (usuario.operador) add(Atalho("Máquinas", "Paradas, OP e perdas", R.drawable.ic_maquina, null, null, !bloqueada) { aoAbrirFuncao("maquinas") })
        if (usuario.mantenedor) {
            add(Atalho("Ordens de serviço", "SS, minhas OS e horas", null, Icons.Filled.Build,
                if (pendenciasOs > 0) "$pendenciasOs" else null, !bloqueada) { aoAbrirFuncao("ordens_servico") })
            if (podeAbrirSs) add(Atalho("Abrir SS", "Pedir manutenção", null, Icons.Filled.Add, null, !bloqueada) { aoAbrirFuncao("abrir_ss") })
        }
        add(Atalho("Meu perfil", "Foto e contato", null, Icons.Filled.Person, null, true, aoAbrirPerfil))
    }
    val c = CoresOee.atual
    Cartao(preenchimento = PaddingValues(horizontal = 8.dp, vertical = 14.dp)) {
        Row(Modifier.fillMaxWidth()) {
            atalhos.forEach { a ->
                Column(
                    Modifier.weight(1f).clip(MaterialTheme.shapes.medium)
                        .alpha(if (a.habilitado) 1f else .45f)
                        .clickable(enabled = a.habilitado, onClick = a.acao)
                        .padding(vertical = 6.dp, horizontal = 2.dp),
                    horizontalAlignment = Alignment.CenterHorizontally,
                ) {
                    Box {
                        Box(
                            Modifier.size(52.dp).clip(MaterialTheme.shapes.medium)
                                .background(Brush.linearGradient(listOf(c.heroiInicio, c.heroiFim))),
                            contentAlignment = Alignment.Center,
                        ) {
                            if (a.icone != null) Icon(painterResource(a.icone), null, Modifier.size(26.dp), tint = c.heroiTexto)
                            if (a.vetor != null) Icon(a.vetor, null, Modifier.size(26.dp), tint = c.heroiTexto)
                        }
                        if (a.selo != null) {
                            Text(
                                a.selo,
                                style = MaterialTheme.typography.labelSmall,
                                color = c.heroiTexto,
                                modifier = Modifier.align(Alignment.TopEnd).offset(x = 6.dp, y = (-6).dp).clip(CircleShape)
                                    .background(c.erro).border(2.dp, MaterialTheme.colorScheme.surface, CircleShape)
                                    .padding(horizontal = 6.dp, vertical = 1.dp),
                            )
                        }
                    }
                    Spacer(Modifier.height(8.dp))
                    Text(a.titulo, style = MaterialTheme.typography.labelMedium, textAlign = TextAlign.Center, maxLines = 2,
                        minLines = 2, overflow = TextOverflow.Ellipsis)
                }
            }
            repeat((4 - atalhos.size).coerceAtLeast(0)) { Spacer(Modifier.weight(1f)) }
        }
    }
}

@Composable
private fun PainelOee(o: OeeInicio, agora: Long) {
    Cartao(preenchimento = PaddingValues(16.dp)) {
        CabecalhoPainel(
            "Eficiência de hoje (OEE)",
            "${o.maquinas} máquinas" + (o.atualizadoEm?.let { " · atualizado ${tempoRelativo(it, agora)}" } ?: ""),
        )
        Spacer(Modifier.height(12.dp))
        Row(verticalAlignment = Alignment.CenterVertically) {
            MedidorAnel(o.oee, "OEE", 118.dp)
            Spacer(Modifier.width(16.dp))
            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                BarraIndicador("Disponibilidade", o.disponibilidade)
                BarraIndicador("Performance", o.performance)
                BarraIndicador("Qualidade", o.qualidade)
            }
        }
        Spacer(Modifier.height(12.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            NumeroResumo("${o.produzindo}", "Produzindo", Situacao.OK, Modifier.weight(1f))
            NumeroResumo("${o.paradas}", "Paradas", if (o.paradas > 0) Situacao.ERRO else Situacao.NEUTRA, Modifier.weight(1f))
            NumeroResumo(inteiroTexto(o.pecas), "Peças hoje", Situacao.NEUTRA, Modifier.weight(1f))
        }
    }
}

@Composable
private fun PainelOs(o: OsInicio, mantenedor: Boolean, aoAbrirOs: (Int) -> Unit, aoVerTodas: () -> Unit) {
    Cartao(preenchimento = PaddingValues(16.dp)) {
        CabecalhoPainel(
            "Ordens de serviço",
            if (o.abertas == 1) "1 OS aberta nas suas áreas" else "${o.abertas} OS abertas nas suas áreas",
            acao = if (mantenedor) {
                { TextButton(onClick = aoVerTodas) { Text("Ver todas") } }
            } else {
                null
            },
        )
        Spacer(Modifier.height(12.dp))
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                NumeroResumo("${o.naFila}", "Na fila", Situacao.NEUTRA, Modifier.weight(1f), lado = true)
                NumeroResumo("${o.emExecucao}", "Em execução", Situacao.OK, Modifier.weight(1f), lado = true)
            }
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                NumeroResumo("${o.aguardando}", "Aguardando", if (o.aguardando > 0) Situacao.ALERTA else Situacao.NEUTRA, Modifier.weight(1f), lado = true)
                NumeroResumo("${o.ssPendentes}", "SS para avaliar", if (o.ssPendentes > 0) Situacao.ERRO else Situacao.NEUTRA, Modifier.weight(1f), lado = true)
            }
        }
        if (o.minhas != null || o.paraAvaliar != null) {
            Spacer(Modifier.height(10.dp))
            Text(
                listOfNotNull(o.minhas?.let { "Minhas OS: $it" }, o.paraAvaliar?.let { "Aguardando avaliação: $it" }).joinToString("  ·  "),
                style = MaterialTheme.typography.labelMedium,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
            )
        }
        if (o.recentes.isNotEmpty()) {
            Spacer(Modifier.height(10.dp))
            HorizontalDivider(color = CoresOee.atual.borda)
            o.recentes.forEach { r ->
                Row(
                    Modifier.fillMaxWidth().clip(MaterialTheme.shapes.small)
                        .clickable(enabled = mantenedor) { aoAbrirOs(r.id) }
                        .padding(vertical = 10.dp),
                    verticalAlignment = Alignment.Top,
                ) {
                    val (cor, _) = corDa(if (r.alta) Situacao.ERRO else Situacao.NEUTRA)
                    Box(Modifier.size(8.dp).clip(CircleShape).background(cor))
                    Spacer(Modifier.width(10.dp))
                    Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Text("OS ${r.numero}", style = MaterialTheme.typography.labelLarge, modifier = Modifier.weight(1f))
                            if (r.alta) {
                                Text("Alta", style = MaterialTheme.typography.labelSmall, color = cor, modifier = Modifier.padding(end = 6.dp))
                            }
                            Selo(r.situacao, if (r.status == "em_execucao") Situacao.OK else if (r.status.startsWith("aguard")) Situacao.ALERTA else Situacao.NEUTRA)
                        }
                        Text(r.titulo, style = MaterialTheme.typography.bodyMedium, maxLines = 1, overflow = TextOverflow.Ellipsis)
                        Text(
                            listOfNotNull(r.maquina, r.emitida?.let { "emitida $it" }).joinToString(" · "),
                            style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                            maxLines = 1, overflow = TextOverflow.Ellipsis,
                        )
                    }
                }
            }
        }
    }
}

@Composable
private fun PainelIntegra(postagens: List<PostagemIntegra>, fonte: FonteImagens?, agora: Long, aoAbrir: (PostagemIntegra) -> Unit) {
    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
        Box(Modifier.padding(horizontal = 4.dp)) { CabecalhoPainel("Integra", "Últimos avisos do mural da empresa") }
        Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            postagens.forEach { p -> CartaoPostagem(p, fonte, agora) { aoAbrir(p) } }
        }
    }
}

@Composable
private fun CartaoPostagem(p: PostagemIntegra, fonte: FonteImagens?, agora: Long, aoTocar: () -> Unit) {
    val c = CoresOee.atual
    Cartao(Modifier.width(272.dp).clip(MaterialTheme.shapes.large).clickable(onClick = aoTocar), preenchimento = PaddingValues(0.dp)) {
        val img = p.imagens.firstOrNull()
        Box(Modifier.fillMaxWidth().aspectRatio(16f / 9f)) {
            if (img != null) {
                ImagemRemota(RepositorioInicio.chaveImagemIntegra(img), fonte, Modifier.fillMaxSize(), descricao = p.titulo)
            } else {
                Box(
                    Modifier.fillMaxSize().background(Brush.linearGradient(listOf(c.heroiInicio, c.heroiFim))),
                    contentAlignment = Alignment.Center,
                ) {
                    Icon(painterResource(R.drawable.ic_integra), null, Modifier.size(44.dp), tint = c.heroiSuave)
                }
            }
            if (p.fixada) SeloInfo("Fixada", Modifier.align(Alignment.TopStart).padding(8.dp))
        }
        Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
            if (p.assunto != null) {
                Text("#${p.assunto}", style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.primary, maxLines = 1)
            }
            Text(p.titulo, style = MaterialTheme.typography.titleSmall, maxLines = 2, overflow = TextOverflow.Ellipsis)
            Text(
                p.texto, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant,
                maxLines = 3, overflow = TextOverflow.Ellipsis, modifier = Modifier.heightIn(min = 60.dp),
            )
            Row(verticalAlignment = Alignment.CenterVertically) {
                AvatarPessoa(p.autor, p.autorId?.takeIf { p.autorTemFoto }?.let { RepositorioInicio.chaveFoto(it, "integra") }, fonte, 24.dp)
                Spacer(Modifier.width(8.dp))
                Column(Modifier.weight(1f)) {
                    Text(p.autor, style = MaterialTheme.typography.labelMedium, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    Text(tempoRelativo(p.quando, agora), style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
                Icon(Icons.Filled.Favorite, null, Modifier.size(15.dp), tint = MaterialTheme.colorScheme.error)
                Spacer(Modifier.width(3.dp))
                Text("${p.curtidas}", style = MaterialTheme.typography.labelMedium)
                Spacer(Modifier.width(10.dp))
                Icon(painterResource(R.drawable.ic_comentario), null, Modifier.size(15.dp), tint = MaterialTheme.colorScheme.onSurfaceVariant)
                Spacer(Modifier.width(3.dp))
                Text("${p.comentarios}", style = MaterialTheme.typography.labelMedium)
            }
        }
    }
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
private fun PainelCardapio(
    c: CardapioInicio,
    fonte: FonteImagens?,
    enviando: Boolean,
    aoPedir: (Int) -> Unit,
    aoCancelar: () -> Unit,
) {
    var ampliar by remember { mutableStateOf(false) }
    var escolhida by remember(c.pedido) { mutableStateOf<Int?>(null) }
    Cartao(preenchimento = PaddingValues(16.dp)) {
        CabecalhoPainel("Cardápio da semana", c.periodo ?: "Restaurante")
        Spacer(Modifier.height(12.dp))
        if (c.atualId != null) {
            val chave = RepositorioInicio.chaveCardapio(c.atualId)
            ImagemRemota(
                chave, fonte,
                Modifier.fillMaxWidth().aspectRatio(4f / 3f).clip(MaterialTheme.shapes.medium).clickable { ampliar = true },
                descricao = "Cardápio da semana",
                escala = androidx.compose.ui.layout.ContentScale.Crop,
            )
            Text(
                "Toque na imagem para ampliar.",
                style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                modifier = Modifier.padding(top = 6.dp),
            )
            if (ampliar) {
                var imagem by remember { mutableStateOf<ImageBitmap?>(fonte?.emMemoria(chave)) }
                LaunchedEffect(chave) { if (imagem == null) imagem = fonte?.carregar(chave) }
                ImagemTelaCheia(imagem, "Cardápio da semana") { ampliar = false }
            }
        } else {
            Text("O cardápio desta semana ainda não foi publicado.", style = MaterialTheme.typography.bodyMedium,
                color = MaterialTheme.colorScheme.onSurfaceVariant)
        }

        Spacer(Modifier.height(14.dp))
        HorizontalDivider(color = CoresOee.atual.borda)
        Spacer(Modifier.height(12.dp))
        Row(verticalAlignment = Alignment.CenterVertically) {
            IconeRedondo(recurso = R.drawable.ic_cardapio, tamanho = 36.dp)
            Spacer(Modifier.width(10.dp))
            Column(Modifier.weight(1f)) {
                Text("Prato light de hoje", style = MaterialTheme.typography.titleSmall)
                Text(
                    if (c.prazoAberto) "Peça até as ${c.ate}." else "Os pedidos de hoje encerraram às ${c.ate}.",
                    style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
            }
        }
        Spacer(Modifier.height(10.dp))
        val pedido = c.pedido
        if (pedido != null) {
            Row(
                Modifier.fillMaxWidth().clip(MaterialTheme.shapes.medium).background(CoresOee.atual.okSuave).padding(12.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Icon(Icons.Filled.Check, null, Modifier.size(20.dp), tint = CoresOee.atual.ok)
                Spacer(Modifier.width(8.dp))
                Column(Modifier.weight(1f)) {
                    Text("Seu pedido: ${pedido.nome}", style = MaterialTheme.typography.titleSmall, color = CoresOee.atual.ok)
                    pedido.observacao?.let { Text(it, style = MaterialTheme.typography.labelMedium) }
                }
                if (c.prazoAberto) TextButton(onClick = aoCancelar, enabled = !enviando) { Text("Cancelar") }
            }
        } else if (c.prazoAberto && c.opcoes.isNotEmpty()) {
            FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                c.opcoes.forEach { o ->
                    FilterChip(
                        selected = escolhida == o.id,
                        onClick = { escolhida = if (escolhida == o.id) null else o.id },
                        label = { Text(o.nome) },
                        leadingIcon = if (escolhida == o.id) {
                            { Icon(Icons.Filled.Check, null, Modifier.size(FilterChipDefaults.IconSize)) }
                        } else {
                            null
                        },
                    )
                }
            }
            Spacer(Modifier.height(8.dp))
            Button(
                onClick = { escolhida?.let(aoPedir) },
                enabled = escolhida != null && !enviando,
                modifier = Modifier.fillMaxWidth().height(48.dp),
                shape = MaterialTheme.shapes.medium,
            ) {
                if (enviando) CircularProgressIndicator(Modifier.size(18.dp), strokeWidth = 2.dp, color = MaterialTheme.colorScheme.onPrimary)
                else Text("Pedir prato light")
            }
        } else if (c.prazoAberto) {
            Text("Nenhuma opção de prato light cadastrada.", style = MaterialTheme.typography.bodyMedium,
                color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

/** Situação dos alertas com a tela apagada e o app fechado: o que falta liberar e um teste. */
@Composable
private fun CartaoAlertas(
    itens: List<br.com.alumbra.oee.alertas.ItemAlerta>,
    aoAjustar: (android.content.Intent) -> Unit,
    aoTestar: () -> Unit,
) {
    val tudoOk = itens.all { it.ok }
    Cartao {
        Row(verticalAlignment = Alignment.CenterVertically) {
            IconeRedondo(vetor = Icons.Filled.Lock, situacao = if (tudoOk) Situacao.OK else Situacao.ERRO, tamanho = 44.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text("Alarme com a tela apagada", style = MaterialTheme.typography.titleMedium)
                Text(
                    if (tudoOk) "Liberado: o celular toca mesmo com o app fechado." else "Falta liberar no celular: toque em cada item.",
                    style = MaterialTheme.typography.bodyMedium,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
            }
        }
        Spacer(Modifier.height(10.dp))
        itens.forEach { item ->
            Row(
                Modifier.fillMaxWidth().clip(MaterialTheme.shapes.small)
                    .clickable(enabled = !item.ok && item.ajuste != null) { item.ajuste?.let(aoAjustar) }
                    .padding(vertical = 8.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Text(item.titulo, style = MaterialTheme.typography.bodyLarge, modifier = Modifier.weight(1f))
                Selo(if (item.ok) "OK" else "Liberar", if (item.ok) Situacao.OK else Situacao.ERRO)
            }
        }
        Spacer(Modifier.height(8.dp))
        OutlinedButton(onClick = aoTestar, modifier = Modifier.fillMaxWidth().height(48.dp), shape = MaterialTheme.shapes.medium) {
            Text("Testar com a tela apagada (toca em 15 s)")
        }
        Text(
            "Em Xiaomi, Samsung e Motorola, libere também \"Início automático\" / \"Sem restrições\" do app na bateria.",
            style = MaterialTheme.typography.bodyMedium,
            color = MaterialTheme.colorScheme.onSurfaceVariant,
            modifier = Modifier.padding(top = 8.dp),
        )
    }
}

/** "agora", "há 5 min", "há 3 h" ou a data, com a hora. */
private fun tempoDesde(momento: Long, agora: Long): String {
    val minutos = (agora - momento) / 60_000
    val hora = SimpleDateFormat("dd/MM HH:mm", Locale("pt", "BR")).format(Date(momento))
    return when {
        minutos < 1 -> "agora há pouco"
        minutos < 60 -> "há $minutos min ($hora)"
        minutos < 48 * 60 -> "há ${minutos / 60} h ($hora)"
        else -> hora
    }
}

/** "Bom dia", "Boa tarde" ou "Boa noite" pela hora local. */
private fun saudacao(agora: Long): String {
    val hora = java.util.Calendar.getInstance(java.util.TimeZone.getTimeZone("America/Sao_Paulo")).apply { timeInMillis = agora }
        .get(java.util.Calendar.HOUR_OF_DAY)
    return when (hora) {
        in 5..11 -> "Bom dia"
        in 12..17 -> "Boa tarde"
        else -> "Boa noite"
    }
}

/** "segunda-feira, 7 de dezembro". */
private fun dataPorExtenso(agora: Long): String =
    SimpleDateFormat("EEEE, d 'de' MMMM", Locale("pt", "BR")).apply { timeZone = java.util.TimeZone.getTimeZone("America/Sao_Paulo") }
        .format(Date(agora))

/** "agora", "5 min", "3 h" ou "2 dias" (para o ladrilho). */
private fun tempoCurto(momento: Long, agora: Long): String {
    val minutos = (agora - momento) / 60_000
    return when {
        minutos < 1 -> "agora"
        minutos < 60 -> "há $minutos min"
        minutos < 48 * 60 -> "há ${minutos / 60} h"
        else -> "há ${minutos / (24 * 60)} dias"
    }
}
