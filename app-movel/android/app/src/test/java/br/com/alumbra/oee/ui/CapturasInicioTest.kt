package br.com.alumbra.oee.ui

import android.graphics.Bitmap
import android.graphics.Canvas
import android.graphics.LinearGradient
import android.graphics.Paint
import android.graphics.Shader
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.asImageBitmap
import app.cash.paparazzi.DeviceConfig
import app.cash.paparazzi.Paparazzi
import br.com.alumbra.oee.inicio.CardapioInicio
import br.com.alumbra.oee.inicio.ConteudoPostagem
import br.com.alumbra.oee.inicio.FonteImagens
import br.com.alumbra.oee.inicio.Inicio
import br.com.alumbra.oee.inicio.OeeInicio
import br.com.alumbra.oee.inicio.OpcaoLight
import br.com.alumbra.oee.inicio.OsInicio
import br.com.alumbra.oee.inicio.OsRecente
import br.com.alumbra.oee.inicio.PedidoLight
import br.com.alumbra.oee.inicio.PostagemIntegra
import br.com.alumbra.oee.perfil.CamposPerfil
import br.com.alumbra.oee.perfil.ConteudoPerfil
import br.com.alumbra.oee.perfil.TelaRecorteFoto
import br.com.alumbra.oee.sessao.HorarioAcesso
import br.com.alumbra.oee.sessao.UsuarioApp
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.requiredHeight
import androidx.compose.foundation.layout.wrapContentHeight
import androidx.compose.ui.unit.dp
import org.junit.Rule
import org.junit.Test

/** Capturas do início com painéis, do perfil, do recorte da foto e da postagem do Integra (0.27.0). */
class CapturasInicioTest {

    @get:Rule
    val paparazzi = Paparazzi(deviceConfig = DeviceConfig.PIXEL_5, maxPercentDifference = 0.1)

    private val agora = 1_765_540_800_000L // 12/12/2026 09:00 (Brasília)

    private val usuario = UsuarioApp(
        nome = "Maria Aparecida Souza", primeiroNome = "Maria", email = "maria.souza@alumbra.com.br",
        perfis = listOf("Operador", "Mantenedor de Produção"), unidades = listOf("manutencao"),
        operador = true, timeline = true, mantenedor = true, aprovarOs = true, solicitarOs = true,
        id = 7, setor = "Injeção", cargo = "Técnica de manutenção", departamento = "Manutenção industrial",
        celular = "(11) 98765-4321", emailContato = null, matricula = "004512", temFoto = true, fotoVersao = "abc",
        horarioAcesso = HorarioAcesso(true, agora + 9 * 3_600_000L, null, null),
    )

    private val postagens = listOf(
        PostagemIntegra(
            1, "Campanha de segurança: dezembro sem acidentes", "Segurança",
            "Neste mês vamos reforçar o uso de EPIs em todas as áreas. Participe do DDS de segunda-feira às 7h no refeitório.",
            "Comunicação Interna", 3, true, agora - 2 * 3_600_000L, true, 48, 12, listOf(10),
        ),
        PostagemIntegra(
            2, "Confraternização de fim de ano", "Eventos",
            "A festa será no dia 19/12 a partir das 12h. Confirme sua presença com o seu gestor até quarta-feira.",
            "Recursos Humanos", 4, true, agora - 26 * 3_600_000L, false, 112, 34, listOf(11),
        ),
        PostagemIntegra(
            3, "Nova linha de injeção em operação", "Produção",
            "A injetora 12 entrou em operação nesta semana com o novo molde de tampas.",
            "Engenharia", null, false, agora - 4 * 24 * 3_600_000L, false, 23, 4, emptyList(),
        ),
    )

    private val inicio = Inicio(
        oee = OeeInicio(72.4, 86.1, 89.3, 94.2, 48_320, 312.0, 24, 18, 5, agora - 60_000),
        os = OsInicio(
            abertas = 17, emExecucao = 6, aguardando = 3, naFila = 8, ssPendentes = 2, minhas = 4, paraAvaliar = 1,
            recentes = listOf(
                OsRecente(1, "2026/0412", "Vazamento de óleo na unidade hidráulica", "Em execução", "em_execucao", true, "Injetora 07", "12/12 07:42"),
                OsRecente(2, "2026/0411", "Trocar resistência do bico", "Ag. material", "aguardando_material", false, "Injetora 03", "11/12 16:10"),
                OsRecente(3, "2026/0409", "Revisão do robô de retirada", "Aberta", "aberta", false, "Robô R2", "11/12 09:05"),
            ),
            podeAbrirApp = true,
        ),
        integra = postagens,
        cardapio = CardapioInicio(
            atualId = 5, periodo = "08/12 a 12/12", observacao = null, prazoAberto = true, ate = "10:00", pedido = null,
            opcoes = listOf(OpcaoLight(1, "Omelete"), OpcaoLight(2, "Omelete de frios"), OpcaoLight(3, "Filé de frango")),
        ),
        recebidoEm = agora - 60_000,
    )

    /** Imagens de mentira (desenhadas), no lugar das do portal. */
    private val fonte = object : FonteImagens {
        private val cache = mutableMapOf<String, ImageBitmap>()
        override fun emMemoria(chave: String): ImageBitmap = cache.getOrPut(chave) { desenhar(chave) }
        override suspend fun carregar(chave: String): ImageBitmap = emMemoria(chave)
    }

    private fun desenhar(chave: String): ImageBitmap = when {
        chave.startsWith("usuarios/") -> retrato(if (chave.contains("/7/")) 0xFF2E7D5B.toInt() else 0xFF5B6BB5.toInt())
        chave.startsWith("cardapio/") -> cardapio()
        chave.endsWith("/10") -> cena(0xFFF4A300.toInt(), 0xFFB54708.toInt(), "SEGURANÇA EM 1º LUGAR")
        else -> cena(0xFF175CD3.toInt(), 0xFF6941C6.toInt(), "BOAS FESTAS")
    }

    private fun retrato(fundo: Int, lado: Int = 400): ImageBitmap {
        val b = Bitmap.createBitmap(lado, lado, Bitmap.Config.ARGB_8888)
        val c = Canvas(b)
        c.drawColor(fundo)
        val p = Paint(Paint.ANTI_ALIAS_FLAG).apply { color = 0xFFF1D3B5.toInt() }
        c.drawCircle(lado / 2f, lado * 0.40f, lado * 0.18f, p)
        p.color = 0xFF1F2A44.toInt()
        c.drawOval(lado * 0.18f, lado * 0.64f, lado * 0.82f, lado * 1.2f, p)
        p.color = 0xFF3B2A20.toInt()
        c.drawArc(lado * 0.31f, lado * 0.20f, lado * 0.69f, lado * 0.50f, 180f, 180f, true, p)
        return b.asImageBitmap()
    }

    private fun cena(de: Int, ate: Int, texto: String): ImageBitmap {
        val b = Bitmap.createBitmap(1280, 720, Bitmap.Config.ARGB_8888)
        val c = Canvas(b)
        val p = Paint(Paint.ANTI_ALIAS_FLAG).apply { shader = LinearGradient(0f, 0f, 1280f, 720f, de, ate, Shader.TileMode.CLAMP) }
        c.drawRect(0f, 0f, 1280f, 720f, p)
        p.shader = null
        p.color = 0x33FFFFFF
        c.drawCircle(1050f, 150f, 260f, p)
        c.drawCircle(180f, 640f, 200f, p)
        p.color = 0xFFFFFFFF.toInt()
        p.textSize = 86f
        p.isFakeBoldText = true
        p.textAlign = Paint.Align.CENTER
        c.drawText(texto, 640f, 390f, p)
        return b.asImageBitmap()
    }

    private fun cardapio(): ImageBitmap {
        val b = Bitmap.createBitmap(1200, 900, Bitmap.Config.ARGB_8888)
        val c = Canvas(b)
        c.drawColor(0xFFFFF8EC.toInt())
        val p = Paint(Paint.ANTI_ALIAS_FLAG).apply { color = 0xFF006A3F.toInt() }
        c.drawRect(0f, 0f, 1200f, 150f, p)
        p.color = 0xFFFFFFFF.toInt()
        p.textSize = 70f
        p.isFakeBoldText = true
        p.textAlign = Paint.Align.CENTER
        c.drawText("CARDÁPIO DA SEMANA", 600f, 100f, p)
        val dias = listOf("SEGUNDA" to "Frango grelhado, arroz, feijão", "TERÇA" to "Carne assada e purê",
            "QUARTA" to "Feijoada completa", "QUINTA" to "Peixe ao molho de ervas", "SEXTA" to "Lasanha à bolonhesa")
        p.textAlign = Paint.Align.LEFT
        dias.forEachIndexed { i, (dia, prato) ->
            val y = 260f + i * 140f
            p.color = 0xFF006A3F.toInt(); p.textSize = 44f; p.isFakeBoldText = true
            c.drawText(dia, 80f, y, p)
            p.color = 0xFF3A3A3A.toInt(); p.textSize = 42f; p.isFakeBoldText = false
            c.drawText(prato, 380f, y, p)
        }
        return b.asImageBitmap()
    }

    @Test
    fun inicio() = paparazzi.snapshot {
        TemaOee(escuro = false) {
            TelaPrincipal(usuario, agora - 5 * 60_000, 48, false, false, null, true, {}, {}, agora = agora,
                pendenciasOs = 3, inicio = inicio, fonte = fonte)
        }
    }

    @Test
    fun inicio_completo() {
        paparazzi.unsafeUpdateConfig(deviceConfig = DeviceConfig.PIXEL_5.copy(screenHeight = 5900))
        paparazzi.snapshot {
            TemaOee(escuro = false) {
                TelaPrincipal(usuario, agora - 5 * 60_000, 48, false, false, null, true, {}, {}, agora = agora,
                    pendenciasOs = 3, inicio = inicio, fonte = fonte)
            }
        }
    }

    /** O início rolado (a tela do celular no tamanho real): [deslocamento] em dp a partir do topo. */
    private fun inicioRolado(deslocamento: Int, escuro: Boolean = false) = paparazzi.snapshot {
        TemaOee(escuro = escuro) {
            androidx.compose.foundation.layout.Box(androidx.compose.ui.Modifier.fillMaxSize()) {
                androidx.compose.foundation.layout.Box(
                    androidx.compose.ui.Modifier
                        .wrapContentHeight(androidx.compose.ui.Alignment.Top, unbounded = true)
                        .requiredHeight(4000.dp)
                        .offset(y = (-deslocamento).dp),
                ) {
                    TelaPrincipal(usuario, agora - 5 * 60_000, 48, false, false, null, true, {}, {}, agora = agora,
                        pendenciasOs = 3, inicio = inicio, fonte = fonte)
                }
            }
        }
    }

    @Test
    fun inicio_parte_2() = inicioRolado(800)

    @Test
    fun inicio_parte_3() = inicioRolado(1600)

    @Test
    fun inicio_escuro_com_pedido_light() {
        paparazzi.unsafeUpdateConfig(deviceConfig = DeviceConfig.PIXEL_5.copy(screenHeight = 5900))
        paparazzi.snapshot {
            TemaOee(escuro = true) {
                TelaPrincipal(usuario, agora - 5 * 60_000, 48, false, false, null, true, {}, {}, agora = agora,
                    inicio = inicio.copy(cardapio = inicio.cardapio!!.copy(pedido = PedidoLight(2, "Omelete de frios", null))),
                    fonte = fonte)
            }
        }
    }

    /** Operador sem acesso às OS: só OEE, Integra e cardápio (e fora da rede, com os painéis guardados). */
    @Test
    fun inicio_operador_sem_conexao() {
        paparazzi.unsafeUpdateConfig(deviceConfig = DeviceConfig.PIXEL_5.copy(screenHeight = 3200))
        paparazzi.snapshot {
            TemaOee(escuro = false) {
                TelaPrincipal(
                    usuario.copy(mantenedor = false, perfis = listOf("Operador"), cargo = "Operadora de injetora", temFoto = false),
                    agora - 3 * 3_600_000L, 48, false, false, null, false, {}, {}, agora = agora,
                    inicio = inicio.copy(os = null, recebidoEm = agora - 40 * 60_000,
                        cardapio = inicio.cardapio!!.copy(prazoAberto = false)),
                    fonte = fonte,
                )
            }
        }
    }

    @Test
    fun perfil() {
        paparazzi.unsafeUpdateConfig(deviceConfig = DeviceConfig.PIXEL_5.copy(screenHeight = 3000))
        paparazzi.snapshot {
            TemaOee(escuro = false) {
                ConteudoPerfil(
                    usuario, fonte, CamposPerfil.de(usuario).copy(celular = "(11) 98765-4321"), {}, salvando = false, ocupadoComFoto = false,
                    retorno = "Foto atualizada no portal e no Microsoft 365." to Situacao.OK,
                    aoVoltar = {}, aoTirarFoto = {}, aoEscolherFoto = {}, aoSalvar = {}, aoSair = {},
                )
            }
        }
    }

    @Test
    fun recorte_da_foto() = paparazzi.snapshot {
        TemaOee(escuro = false) {
            TelaRecorteFoto(retrato(0xFF6B8F71.toInt(), 1200), enviando = false, aoCancelar = {}, aoConfirmar = {}, zoomInicial = 1.4f)
        }
    }

    @Test
    fun postagem_do_integra() = paparazzi.snapshot {
        TemaOee(escuro = false) {
            ConteudoPostagem(postagens[0].copy(imagens = listOf(10, 11)), carregando = false, erro = null, fonte = fonte, aoVoltar = {}, agora = agora)
        }
    }
}
