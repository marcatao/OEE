package br.com.alumbra.oee.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ExitToApp
import androidx.compose.material.icons.automirrored.filled.KeyboardArrowRight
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
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.VerticalDivider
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
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.luminance
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import br.com.alumbra.oee.BuildConfig
import br.com.alumbra.oee.R
import br.com.alumbra.oee.inicio.AvatarPessoa
import br.com.alumbra.oee.inicio.BarraIndicador
import br.com.alumbra.oee.inicio.CardapioInicio
import br.com.alumbra.oee.inicio.FonteImagens
import br.com.alumbra.oee.inicio.ImagemRemota
import br.com.alumbra.oee.inicio.ImagemTelaCheia
import br.com.alumbra.oee.inicio.Inicio
import br.com.alumbra.oee.inicio.MedidorAnel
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
 * Início do app (0.28.0, visual revisto): topo verde compacto com a pessoa e a situação numa faixa (conexão,
 * sincronização, horário liberado), atalhos em grade e as seções que o acesso libera (GET /api/app/inicio) — OEE de
 * hoje, ordens de serviço, Integra (destaque + lista) e restaurante (cardápio e prato light). Cada seção tem o título
 * fora do cartão; números em faixas com divisórias. Sem conexão, mostra os últimos painéis recebidos.
 */
@Composable
fun TelaPrincipal(
    usuario: UsuarioApp,
    ultimaSincronizacao: Long,
    horasOffline: Int,
    bloqueada: Boolean,
    sincronizando: Boolean,
    mensagem: String?,
    online: Boolean,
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
        Topo(usuario, agora, fonte, online, ultimaSincronizacao, bloqueada, sincronizando, aoSincronizar, aoAbrirPerfil)

        Column(
            Modifier.padding(start = 16.dp, end = 16.dp, top = 16.dp),
            verticalArrangement = Arrangement.spacedBy(24.dp),
        ) {
            if (bloqueada || mensagem != null || cartaoAtualizacao != null) {
                Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    if (bloqueada) {
                        Aviso(
                            titulo = "Aplicativo bloqueado",
                            texto = "Passaram mais de $horasOffline h sem sincronizar. Conecte-se à internet e toque em atualizar (no topo).",
                            situacao = Situacao.ERRO,
                        )
                    }
                    if (mensagem != null) Aviso(texto = mensagem, situacao = Situacao.ERRO)
                    cartaoAtualizacao?.invoke()
                }
            }

            AcessoRapido(usuario, bloqueada, pendenciasOs, inicio?.os?.podeAbrirApp == true, aoAbrirFuncao, aoAbrirPerfil)

            if (inicio == null) {
                if (carregandoInicio) {
                    Painel {
                        Row(Modifier.padding(16.dp), verticalAlignment = Alignment.CenterVertically) {
                            CircularProgressIndicator(Modifier.size(20.dp), strokeWidth = 2.dp)
                            Spacer(Modifier.width(12.dp))
                            Text("Carregando os painéis…", style = MaterialTheme.typography.bodyMedium)
                        }
                    }
                } else if (erroInicio != null) {
                    Aviso(titulo = "Painéis indisponíveis", texto = erroInicio, situacao = Situacao.ALERTA)
                }
            } else {
                if (erroInicio != null || !online) {
                    Row(
                        Modifier.fillMaxWidth().clip(MaterialTheme.shapes.small).background(CoresOee.atual.alertaSuave)
                            .padding(horizontal = 12.dp, vertical = 8.dp),
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Icon(painterResource(R.drawable.ic_wifi_off), null, Modifier.size(16.dp), tint = CoresOee.atual.alerta)
                        Spacer(Modifier.width(8.dp))
                        Text(
                            "Sem conexão com o portal · painéis de ${tempoRelativo(inicio.recebidoEm, agora)}",
                            style = MaterialTheme.typography.labelMedium, color = CoresOee.atual.alerta,
                        )
                    }
                }
                inicio.oee?.let { PainelOee(it, agora) }
                inicio.os?.let { PainelOs(it, usuario.ordensServico, aoAbrirOs) { aoAbrirFuncao("ordens_servico") } }
                inicio.integra?.takeIf { it.isNotEmpty() }?.let { PainelIntegra(it, fonte, agora, aoAbrirPostagem) }
                inicio.cardapio?.let { PainelCardapio(it, fonte, enviandoLight, aoPedirLight, aoCancelarLight) }
            }

            if (itensAlerta != null) {
                Secao("Alarme do celular") { CartaoAlertas(itensAlerta, aoAjustarAlerta, aoTestarAlerta) }
            }

            Column(Modifier.fillMaxWidth().navigationBarsPadding().padding(bottom = 8.dp)) {
                HorizontalDivider(color = CoresOee.atual.borda)
                Row(Modifier.fillMaxWidth().padding(top = 4.dp), verticalAlignment = Alignment.CenterVertically) {
                    Text(
                        "OEE Alumbra ${BuildConfig.VERSION_NAME} · build ${BuildConfig.VERSION_CODE}",
                        style = MaterialTheme.typography.labelSmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant,
                        modifier = Modifier.weight(1f),
                    )
                    TextButton(onClick = { confirmarSaida = true }) {
                        Icon(Icons.AutoMirrored.Filled.ExitToApp, null, Modifier.size(16.dp))
                        Spacer(Modifier.width(6.dp))
                        Text("Sair", style = MaterialTheme.typography.labelMedium)
                    }
                }
            }
        }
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

/** Topo verde: marca, atualizar e foto (abre o perfil); saudação; situação numa faixa só. */
@OptIn(ExperimentalLayoutApi::class)
@Composable
private fun Topo(
    usuario: UsuarioApp,
    agora: Long,
    fonte: FonteImagens?,
    online: Boolean,
    ultima: Long,
    bloqueada: Boolean,
    sincronizando: Boolean,
    aoSincronizar: () -> Unit,
    aoAbrirPerfil: () -> Unit,
) {
    val c = CoresOee.atual
    Column(
        Modifier
            .fillMaxWidth()
            .background(c.heroiInicio)
            .statusBarsPadding()
            .padding(start = 16.dp, end = 8.dp, top = 6.dp, bottom = 16.dp),
    ) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            LogoAlumbra(28.dp)
            Spacer(Modifier.width(10.dp))
            Text("OEE Alumbra", style = MaterialTheme.typography.titleSmall, color = c.heroiTexto, modifier = Modifier.weight(1f))
            IconButton(onClick = aoSincronizar, enabled = online && !sincronizando) {
                if (sincronizando) {
                    CircularProgressIndicator(Modifier.size(18.dp), strokeWidth = 2.dp, color = c.heroiTexto)
                } else {
                    Icon(Icons.Filled.Refresh, "Atualizar", tint = if (online) c.heroiTexto else c.heroiSuave)
                }
            }
            IconButton(onClick = aoAbrirPerfil) {
                AvatarPessoa(
                    usuario.nome,
                    if (usuario.temFoto) RepositorioInicio.chaveFoto(usuario.id, usuario.fotoVersao) else null,
                    fonte,
                    34.dp,
                    contorno = c.heroiSuave,
                )
            }
        }
        Spacer(Modifier.height(14.dp))
        Text(
            "${saudacao(agora)}, ${usuario.primeiroNome}",
            style = MaterialTheme.typography.headlineSmall, color = c.heroiTexto, maxLines = 1, overflow = TextOverflow.Ellipsis,
            modifier = Modifier.padding(end = 8.dp),
        )
        Text(
            listOfNotNull(dataPorExtenso(agora).replaceFirstChar { it.uppercase() }, usuario.cargo).joinToString(" · "),
            style = MaterialTheme.typography.bodyMedium, color = c.heroiSuave, maxLines = 1, overflow = TextOverflow.Ellipsis,
            modifier = Modifier.padding(end = 8.dp),
        )
        Spacer(Modifier.height(14.dp))
        // Situação: conexão · sincronização · horário liberado, numa faixa translúcida.
        FlowRow(
            Modifier.padding(end = 8.dp).clip(MaterialTheme.shapes.small).background(c.heroiTexto.copy(alpha = .12f))
                .padding(horizontal = 12.dp, vertical = 7.dp),
            horizontalArrangement = Arrangement.spacedBy(14.dp),
            verticalArrangement = Arrangement.spacedBy(4.dp),
        ) {
            ItemSituacao(if (online) "Online" else "Sem conexão", ponto = if (online) c.heroiTexto else corAlertaNoTopo(), alerta = !online)
            ItemSituacao(
                if (bloqueada) "Bloqueado" else if (ultima > 0) "Sincronizado ${tempoCurto(ultima, agora)}" else "Nunca sincronizado",
                alerta = bloqueada || ultima == 0L,
            )
            usuario.horarioAcesso?.ate?.let { ate -> ItemSituacao("Liberado até ${horaLocal(ate)}") }
        }
    }
}

@Composable
private fun ItemSituacao(texto: String, ponto: Color? = null, alerta: Boolean = false) {
    val c = CoresOee.atual
    Row(verticalAlignment = Alignment.CenterVertically) {
        if (ponto != null) {
            Box(Modifier.size(7.dp).clip(CircleShape).background(ponto))
            Spacer(Modifier.width(6.dp))
        }
        Text(texto, style = MaterialTheme.typography.labelMedium, color = if (alerta) corAlertaNoTopo() else c.heroiTexto, maxLines = 1)
    }
}

/** Cor de alerta legível sobre o verde do topo: a mais clara das duas (o âmbar claro no tema claro, o forte no escuro). */
@Composable
private fun corAlertaNoTopo(): Color {
    val c = CoresOee.atual
    return if (c.alerta.luminance() > c.alertaSuave.luminance()) c.alerta else c.alertaSuave
}

/** Seção do início: título (e complemento) fora do cartão, com uma ação à direita ("Ver todas"). */
@Composable
private fun Secao(
    titulo: String,
    complemento: String? = null,
    acao: String? = null,
    aoAcao: () -> Unit = {},
    conteudo: @Composable ColumnScope.() -> Unit,
) {
    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
        Row(Modifier.fillMaxWidth().padding(start = 2.dp).height(32.dp), verticalAlignment = Alignment.CenterVertically) {
            Text(titulo, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = MaterialTheme.colorScheme.onBackground)
            if (complemento != null) {
                Text(
                    "  ·  $complemento", style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant,
                    maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f),
                )
            } else {
                Spacer(Modifier.weight(1f))
            }
            if (acao != null) {
                Row(
                    Modifier.clip(MaterialTheme.shapes.small).clickable(onClick = aoAcao).padding(start = 8.dp, top = 4.dp, bottom = 4.dp),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Text(acao, style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.primary)
                    Icon(Icons.AutoMirrored.Filled.KeyboardArrowRight, null, Modifier.size(18.dp), tint = MaterialTheme.colorScheme.primary)
                }
            }
        }
        conteudo()
    }
}

/** Cartão plano (só a borda): base dos painéis do início. */
@Composable
private fun Painel(modifier: Modifier = Modifier, conteudo: @Composable ColumnScope.() -> Unit) {
    Surface(
        modifier = modifier.fillMaxWidth(),
        shape = MaterialTheme.shapes.medium,
        color = MaterialTheme.colorScheme.surface,
        border = androidx.compose.foundation.BorderStroke(1.dp, CoresOee.atual.borda),
    ) {
        Column(content = conteudo)
    }
}

/** Faixa de números separados por divisórias verticais. */
@Composable
private fun FaixaNumeros(modifier: Modifier = Modifier, conteudo: @Composable RowScope.() -> Unit) {
    Row(modifier.fillMaxWidth().height(IntrinsicSize.Min).padding(vertical = 14.dp), content = conteudo)
}

@Composable
private fun RowScope.Numero(valor: String, rotulo: String, cor: Color = MaterialTheme.colorScheme.onSurface, ultimo: Boolean = false) {
    Column(Modifier.weight(1f).padding(horizontal = 4.dp), horizontalAlignment = Alignment.CenterHorizontally) {
        Text(valor, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold, color = cor, maxLines = 1)
        Text(
            rotulo, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
            maxLines = 1, overflow = TextOverflow.Ellipsis, textAlign = TextAlign.Center,
        )
    }
    if (!ultimo) VerticalDivider(Modifier.fillMaxHeight().padding(vertical = 4.dp), color = CoresOee.atual.borda)
}

/** Atalhos das funções liberadas, em grade de dois (ícone, nome e o que faz). */
@Composable
private fun AcessoRapido(
    usuario: UsuarioApp,
    bloqueada: Boolean,
    pendenciasOs: Int,
    podeAbrirSs: Boolean,
    aoAbrirFuncao: (String) -> Unit,
    aoAbrirPerfil: () -> Unit,
) {
    data class Atalho(val titulo: String, val detalhe: String, val icone: Int?, val vetor: ImageVector?, val selo: Int, val habilitado: Boolean, val acao: () -> Unit)

    val atalhos = buildList {
        if (usuario.operador) add(Atalho("Máquinas", "Paradas e OP", R.drawable.ic_maquina, null, 0, !bloqueada) { aoAbrirFuncao("maquinas") })
        if (usuario.ordensServico) {
            add(Atalho(if (usuario.soSolicitante) "Meus chamados" else "Serviços", "SS e OS", null, Icons.Filled.Build, pendenciasOs, !bloqueada) { aoAbrirFuncao("ordens_servico") })
            if (podeAbrirSs) add(Atalho("Abrir SS", "Pedir serviço", null, Icons.Filled.Add, 0, !bloqueada) { aoAbrirFuncao("abrir_ss") })
        }
        add(Atalho("Meu perfil", "Foto e contato", null, Icons.Filled.Person, 0, true, aoAbrirPerfil))
    }
    Secao("Acesso rápido") {
        atalhos.chunked(2).forEach { linha ->
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                linha.forEach { a ->
                    Painel(Modifier.weight(1f).alpha(if (a.habilitado) 1f else .5f)) {
                        Row(
                            Modifier.fillMaxWidth().clickable(enabled = a.habilitado, onClick = a.acao).padding(12.dp),
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            Box(
                                Modifier.size(40.dp).clip(MaterialTheme.shapes.small).background(MaterialTheme.colorScheme.primaryContainer),
                                contentAlignment = Alignment.Center,
                            ) {
                                val cor = MaterialTheme.colorScheme.onPrimaryContainer
                                if (a.icone != null) Icon(painterResource(a.icone), null, Modifier.size(22.dp), tint = cor)
                                if (a.vetor != null) Icon(a.vetor, null, Modifier.size(22.dp), tint = cor)
                            }
                            Spacer(Modifier.width(10.dp))
                            Column(Modifier.weight(1f)) {
                                Text(a.titulo, style = MaterialTheme.typography.titleSmall, maxLines = 1, overflow = TextOverflow.Ellipsis)
                                Text(
                                    a.detalhe, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                                    maxLines = 1, overflow = TextOverflow.Ellipsis,
                                )
                            }
                            if (a.selo > 0) {
                                Spacer(Modifier.width(4.dp))
                                Text(
                                    "${a.selo}", style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onError,
                                    modifier = Modifier.clip(CircleShape).background(MaterialTheme.colorScheme.error)
                                        .padding(horizontal = 7.dp, vertical = 2.dp),
                                )
                            }
                        }
                    }
                }
                if (linha.size == 1) Spacer(Modifier.weight(1f))
            }
        }
    }
}

@Composable
private fun PainelOee(o: OeeInicio, agora: Long) {
    val c = CoresOee.atual
    Secao(
        "Eficiência de hoje",
        "${o.maquinas} máquinas" + (o.atualizadoEm?.let { " · ${tempoRelativo(it, agora)}" } ?: ""),
    ) {
        Painel {
            Row(Modifier.padding(16.dp), verticalAlignment = Alignment.CenterVertically) {
                MedidorAnel(o.oee, "OEE", 108.dp)
                Spacer(Modifier.width(18.dp))
                Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    BarraIndicador("Disponibilidade", o.disponibilidade)
                    BarraIndicador("Performance", o.performance)
                    BarraIndicador("Qualidade", o.qualidade)
                }
            }
            HorizontalDivider(color = c.borda)
            FaixaNumeros {
                Numero("${o.produzindo}", "Produzindo", c.ok)
                Numero("${o.paradas}", "Paradas", if (o.paradas > 0) c.erro else MaterialTheme.colorScheme.onSurface)
                Numero(inteiroTexto(o.pecas), "Peças hoje", ultimo = true)
            }
        }
    }
}

@Composable
private fun PainelOs(o: OsInicio, mantenedor: Boolean, aoAbrirOs: (Int) -> Unit, aoVerTodas: () -> Unit) {
    val c = CoresOee.atual
    Secao(
        "Ordens de serviço",
        if (o.abertas == 1) "1 aberta" else "${o.abertas} abertas",
        acao = if (mantenedor) "Ver todas" else null,
        aoAcao = aoVerTodas,
    ) {
        Painel {
            FaixaNumeros {
                Numero("${o.naFila}", "Na fila")
                Numero("${o.emExecucao}", "Execução", c.ok)
                Numero("${o.aguardando}", "Aguardando", if (o.aguardando > 0) c.alerta else MaterialTheme.colorScheme.onSurface)
                Numero("${o.ssPendentes}", "SS novas", if (o.ssPendentes > 0) c.erro else MaterialTheme.colorScheme.onSurface, ultimo = true)
            }
            if (o.minhas != null || o.paraAvaliar != null) {
                Row(
                    Modifier.fillMaxWidth().background(MaterialTheme.colorScheme.surfaceVariant).padding(horizontal = 16.dp, vertical = 8.dp),
                    horizontalArrangement = Arrangement.spacedBy(16.dp),
                ) {
                    o.minhas?.let { Text("Minhas OS: $it", style = MaterialTheme.typography.labelMedium) }
                    o.paraAvaliar?.let { Text("Aguardando avaliação: $it", style = MaterialTheme.typography.labelMedium) }
                }
            }
            o.recentes.forEach { r ->
                HorizontalDivider(color = c.borda)
                Row(
                    Modifier.fillMaxWidth().clickable(enabled = mantenedor) { aoAbrirOs(r.id) }
                        .padding(horizontal = 16.dp, vertical = 12.dp),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Text("OS ${r.numero}", style = MaterialTheme.typography.titleSmall)
                            if (r.alta) {
                                Spacer(Modifier.width(8.dp))
                                Text(
                                    "ALTA", style = MaterialTheme.typography.labelSmall, color = c.erro,
                                    modifier = Modifier.clip(RoundedCornerShape(4.dp)).background(c.erroSuave).padding(horizontal = 5.dp, vertical = 1.dp),
                                )
                            }
                        }
                        Text(r.titulo, style = MaterialTheme.typography.bodyMedium, maxLines = 1, overflow = TextOverflow.Ellipsis)
                        Text(
                            listOfNotNull(r.maquina, r.emitida).joinToString(" · "),
                            style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                            maxLines = 1, overflow = TextOverflow.Ellipsis,
                        )
                    }
                    Spacer(Modifier.width(8.dp))
                    Selo(r.situacao, if (r.status == "em_execucao") Situacao.OK else if (r.status.startsWith("aguard")) Situacao.ALERTA else Situacao.NEUTRA)
                }
            }
        }
    }
}

@Composable
private fun PainelIntegra(postagens: List<PostagemIntegra>, fonte: FonteImagens?, agora: Long, aoAbrir: (PostagemIntegra) -> Unit) {
    Secao("Integra", "Mural da empresa") {
        val destaque = postagens.first()
        PostagemDestaque(destaque, fonte, agora) { aoAbrir(destaque) }
        val outras = postagens.drop(1)
        if (outras.isNotEmpty()) {
            Painel {
                outras.forEachIndexed { i, p ->
                    if (i > 0) HorizontalDivider(color = CoresOee.atual.borda)
                    LinhaPostagem(p, fonte, agora) { aoAbrir(p) }
                }
            }
        }
    }
}

@Composable
private fun PostagemDestaque(p: PostagemIntegra, fonte: FonteImagens?, agora: Long, aoTocar: () -> Unit) {
    Painel(Modifier.clip(MaterialTheme.shapes.medium).clickable(onClick = aoTocar)) {
        val img = p.imagens.firstOrNull()
        if (img != null) {
            Box(Modifier.fillMaxWidth().aspectRatio(16f / 9f)) {
                ImagemRemota(RepositorioInicio.chaveImagemIntegra(img), fonte, Modifier.fillMaxSize(), descricao = p.titulo)
                if (p.fixada) SeloInfo("Fixada", Modifier.align(Alignment.TopStart).padding(10.dp))
            }
        }
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
            if (p.assunto != null || (img == null && p.fixada)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    p.assunto?.let { Text(it.uppercase(), style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.primary) }
                    if (img == null && p.fixada) {
                        Spacer(Modifier.width(8.dp))
                        SeloInfo("Fixada")
                    }
                }
            }
            Text(p.titulo, style = MaterialTheme.typography.titleMedium, maxLines = 2, overflow = TextOverflow.Ellipsis)
            Text(
                p.texto, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant,
                maxLines = 2, overflow = TextOverflow.Ellipsis,
            )
            Spacer(Modifier.height(2.dp))
            Row(verticalAlignment = Alignment.CenterVertically) {
                AvatarPessoa(p.autor, p.autorId?.takeIf { p.autorTemFoto }?.let { RepositorioInicio.chaveFoto(it, "integra") }, fonte, 28.dp)
                Spacer(Modifier.width(8.dp))
                Text(
                    "${p.autor} · ${tempoRelativo(p.quando, agora)}", style = MaterialTheme.typography.labelMedium,
                    color = MaterialTheme.colorScheme.onSurfaceVariant, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f),
                )
                Interacoes(p)
            }
        }
    }
}

@Composable
private fun LinhaPostagem(p: PostagemIntegra, fonte: FonteImagens?, agora: Long, aoTocar: () -> Unit) {
    Row(
        Modifier.fillMaxWidth().clickable(onClick = aoTocar).padding(12.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        val img = p.imagens.firstOrNull()
        Miniatura(img?.let { RepositorioInicio.chaveImagemIntegra(it) }, fonte, R.drawable.ic_integra, 64.dp)
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            p.assunto?.let { Text(it.uppercase(), style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.primary, maxLines = 1) }
            Text(p.titulo, style = MaterialTheme.typography.titleSmall, maxLines = 2, overflow = TextOverflow.Ellipsis)
            Text(
                "${p.autor} · ${tempoRelativo(p.quando, agora)}", style = MaterialTheme.typography.labelSmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant, maxLines = 1, overflow = TextOverflow.Ellipsis,
            )
        }
    }
}

/** Curtidas e comentários da postagem. */
@Composable
private fun Interacoes(p: PostagemIntegra) {
    val suave = MaterialTheme.colorScheme.onSurfaceVariant
    Icon(Icons.Filled.Favorite, null, Modifier.size(14.dp), tint = MaterialTheme.colorScheme.error)
    Spacer(Modifier.width(3.dp))
    Text("${p.curtidas}", style = MaterialTheme.typography.labelMedium, color = suave)
    Spacer(Modifier.width(10.dp))
    Icon(painterResource(R.drawable.ic_comentario), null, Modifier.size(14.dp), tint = suave)
    Spacer(Modifier.width(3.dp))
    Text("${p.comentarios}", style = MaterialTheme.typography.labelMedium, color = suave)
}

/** Imagem quadrada pequena (ou o ícone num fundo verde claro, sem imagem). */
@Composable
private fun Miniatura(chave: String?, fonte: FonteImagens?, icone: Int, tamanho: Dp, modifier: Modifier = Modifier) {
    val vazio: @Composable () -> Unit = {
        Box(Modifier.fillMaxSize().background(MaterialTheme.colorScheme.primaryContainer), contentAlignment = Alignment.Center) {
            Icon(painterResource(icone), null, Modifier.size(tamanho * .42f), tint = MaterialTheme.colorScheme.onPrimaryContainer)
        }
    }
    if (chave == null) {
        Box(modifier.size(tamanho).clip(MaterialTheme.shapes.small)) { vazio() }
    } else {
        ImagemRemota(chave, fonte, modifier.size(tamanho).clip(MaterialTheme.shapes.small), semImagem = vazio)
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
    val cores = CoresOee.atual
    Secao("Restaurante", c.periodo) {
        Painel {
            // Cardápio da semana: miniatura; o toque amplia em tela cheia.
            val chave = c.atualId?.let { RepositorioInicio.chaveCardapio(it) }
            Row(
                Modifier.fillMaxWidth().clickable(enabled = chave != null) { ampliar = true }.padding(12.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Miniatura(chave, fonte, R.drawable.ic_cardapio, 64.dp)
                Spacer(Modifier.width(12.dp))
                Column(Modifier.weight(1f)) {
                    Text("Cardápio da semana", style = MaterialTheme.typography.titleSmall)
                    Text(
                        if (chave != null) "Toque para ver o cardápio" else "Ainda não publicado nesta semana",
                        style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant,
                    )
                }
                if (chave != null) Icon(Icons.AutoMirrored.Filled.KeyboardArrowRight, null, tint = MaterialTheme.colorScheme.onSurfaceVariant)
            }
            if (ampliar && chave != null) {
                var imagem by remember { mutableStateOf<ImageBitmap?>(fonte?.emMemoria(chave)) }
                LaunchedEffect(chave) { if (imagem == null) imagem = fonte?.carregar(chave) }
                ImagemTelaCheia(imagem, "Cardápio da semana") { ampliar = false }
            }

            HorizontalDivider(color = cores.borda)
            Column(Modifier.padding(16.dp)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text("Prato de hoje", style = MaterialTheme.typography.titleSmall, modifier = Modifier.weight(1f))
                    Text(
                        if (c.prazoAberto) "até ${c.ate}" else "encerrado às ${c.ate}",
                        style = MaterialTheme.typography.labelMedium,
                        color = if (c.prazoAberto) MaterialTheme.colorScheme.onSurfaceVariant else cores.alerta,
                    )
                }
                val pedido = c.pedido
                if (pedido != null) {
                    Spacer(Modifier.height(10.dp))
                    Row(
                        Modifier.fillMaxWidth().clip(MaterialTheme.shapes.small).background(cores.okSuave)
                            .padding(start = 12.dp, top = 4.dp, bottom = 4.dp, end = 4.dp),
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Icon(Icons.Filled.Check, null, Modifier.size(18.dp), tint = cores.ok)
                        Spacer(Modifier.width(8.dp))
                        Column(Modifier.weight(1f).padding(vertical = 6.dp)) {
                            Text("Pedido: ${pedido.nome}", style = MaterialTheme.typography.titleSmall, color = cores.ok)
                            pedido.observacao?.let { Text(it, style = MaterialTheme.typography.labelMedium) }
                        }
                        if (c.prazoAberto) TextButton(onClick = aoCancelar, enabled = !enviando) { Text("Cancelar") }
                    }
                } else if (c.prazoAberto && c.opcoes.isNotEmpty()) {
                    Spacer(Modifier.height(8.dp))
                    FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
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
                        modifier = Modifier.fillMaxWidth().height(44.dp),
                        shape = MaterialTheme.shapes.small,
                    ) {
                        if (enviando) {
                            CircularProgressIndicator(Modifier.size(18.dp), strokeWidth = 2.dp, color = MaterialTheme.colorScheme.onPrimary)
                        } else {
                            Text(if (escolhida == null) "Escolha uma opção" else "Pedir prato")
                        }
                    }
                } else if (c.prazoAberto) {
                    Spacer(Modifier.height(6.dp))
                    Text("Nenhuma opção de prato cadastrada.", style = MaterialTheme.typography.bodyMedium,
                        color = MaterialTheme.colorScheme.onSurfaceVariant)
                } else {
                    Spacer(Modifier.height(6.dp))
                    Text("Você não pediu prato para hoje.", style = MaterialTheme.typography.bodyMedium,
                        color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
                Spacer(Modifier.height(8.dp))
                Text("Os outros dias da semana: no portal, módulo Cardápio (cada dia até as ${c.ate} do próprio dia).",
                    style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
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
