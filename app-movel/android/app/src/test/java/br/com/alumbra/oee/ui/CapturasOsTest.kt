package br.com.alumbra.oee.ui

import androidx.compose.foundation.layout.Box
import app.cash.paparazzi.DeviceConfig
import app.cash.paparazzi.Paparazzi
import br.com.alumbra.oee.os.AlertaNovaSs
import br.com.alumbra.oee.os.ApontamentoOs
import br.com.alumbra.oee.os.ApontarComo
import br.com.alumbra.oee.os.BotaoMidia
import br.com.alumbra.oee.os.CabecalhoFila
import br.com.alumbra.oee.os.CartaoApontamentoHoras
import br.com.alumbra.oee.os.CartaoEstoqueOs
import br.com.alumbra.oee.os.ComoNaOs
import br.com.alumbra.oee.os.EstoqueOs
import br.com.alumbra.oee.os.ItemEstoqueOs
import br.com.alumbra.oee.os.ProdutoEstoqueOs
import br.com.alumbra.oee.os.FiltroFila
import br.com.alumbra.oee.os.Opcao
import br.com.alumbra.oee.os.CartaoOs
import br.com.alumbra.oee.os.CartaoSs
import br.com.alumbra.oee.os.ConteudoAvaliacao
import br.com.alumbra.oee.os.OsApp
import br.com.alumbra.oee.os.SsApp
import br.com.alumbra.oee.os.TelaApontamentoTravado
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.ui.unit.dp
import org.junit.Rule
import org.junit.Test

/** Capturas da função Ordens de serviço: ./gradlew recordPaparazziDebug */
class CapturasOsTest {

    @get:Rule
    val paparazzi = Paparazzi(deviceConfig = DeviceConfig.PIXEL_5, maxPercentDifference = 0.1)

    private val agora = 1_763_400_000_000L
    private val ss = SsApp(1, "000123", "Vazamento de óleo no cilindro", "Vazamento forte de óleo no cilindro de fechamento, máquina parou.",
        "Aguardando análise", "Alta", "Corretiva", "INJ-01 · Injetora 01", true, "Mecânica", "Ana Souza", "17/11/2026 14:05", null, null)
    private val os = OsApp(7, "000045", "Vazamento de óleo no cilindro", "em_execucao", "Em execução", "Alta", "INJ-01 · Injetora 01", true,
        "Mecânica", "1001 · INJECAO", "Injeção", "Ana Souza", "João Mecânico",
        descricao = "Vazamento forte de óleo no cilindro de fechamento.", solucao = "Troca da vedação do cilindro e reaperto das conexões.",
        abertura = "17/11/2026 14:05", concluidaEm = "17/11/2026 16:10", totalMinutos = 95,
        apontamentos = listOf(ApontamentoOs(1, 7, "João Mecânico", null, "17/11/2026 14:35", "17/11/2026 16:10", 95, "Troca da vedação do cilindro")))
    private val ap = ApontamentoOs(1, 7, "João Mecânico", java.time.Instant.ofEpochMilli(agora - (47 * 60_000 + 12_000)).toString(), "17/11/2026 14:35", null, 0, null)

    @Test
    fun alerta_e_listas() = paparazzi.snapshot {
        TemaOee(escuro = false) {
            Box {
                androidx.compose.foundation.layout.Column(
                    androidx.compose.ui.Modifier.padding(top = 330.dp, start = 16.dp, end = 16.dp),
                    verticalArrangement = androidx.compose.foundation.layout.Arrangement.spacedBy(10.dp),
                ) {
                    CartaoSs(ss, assumindo = false) {}
                    CartaoOs(os.copy(maquinaParada = false, prioridade = "Média")) {}
                }
                AlertaNovaSs(listOf(ss, ss.copy(id = 2, titulo = "Troca de lâmpada", maquinaParada = false, maquina = null)), null, {}, {}, {})
            }
        }
    }

    @Test
    fun apontamento_travado() = paparazzi.snapshot {
        TemaOee(escuro = false) {
            TelaApontamentoTravado(os, ap, 0, null, false, null, { _, _, _, _ -> }, {}, agoraFixo = agora)
        }
    }

    @Test
    fun avaliacao() = paparazzi.snapshot {
        TemaOee(escuro = false) {
            ConteudoAvaliacao(os.copy(status = "concluida"), null, {}) { _, _, _, _, _ -> }
        }
    }

    @Test
    fun minhas_os_apontar_como() = paparazzi.snapshot {
        val como = ApontarComo(3, "Bruno Mecânico", eu = false, jornada = "Seg–Sex 07:00–17:00", hojeMinutos = 75,
            opcoes = listOf(Opcao("1", "Eu (Lucas Machado)"), Opcao("3", "Bruno Mecânico")),
            situacoes = listOf(Opcao("aberta", "Aberta"), Opcao("em_execucao", "Em execução"), Opcao("aguardando_material", "Aguardando material"),
                Opcao("aguard_solicitante", "Aguardando solicitante")),
            responsavel = listOf(Opcao("todas", "Todas"), Opcao("minhas", "Só as minhas"), Opcao("sem", "Sem responsável"), Opcao("compartilhadas", "Compartilhadas")))
        TemaOee(escuro = true) {
            androidx.compose.foundation.layout.Column(
                androidx.compose.ui.Modifier.padding(16.dp),
                verticalArrangement = androidx.compose.foundation.layout.Arrangement.spacedBy(10.dp),
            ) {
                CabecalhoFila(como, FiltroFila(de = "2026-12-01", situacoes = setOf("aberta", "em_execucao"), responsavel = "compartilhadas"), 1, {}, {})
                CartaoOs(os.copy(emitidaEm = "05/12/2026", nomesMantenedores = listOf("Bruno Mecânico", "Lucas Machado"))) {}
            }
        }
    }

    @Test
    fun os_apontamento_e_estoque() = paparazzi.snapshot {
        val d = os.copy(
            status = "em_execucao", podeExecutar = true, podeLancarHoras = true,
            apontarComo = listOf(ComoNaOs(1, "Eu (João Mecânico)", true), ComoNaOs(2, "Pedro Eletricista", false)),
            apontamentos = listOf(
                ApontamentoOs(1, 7, "João Mecânico", null, "17/11/2026 14:35", "17/11/2026 16:10", 95, "Troca da vedação do cilindro",
                    mantenedorId = 1, minutosNormais = 85, minutosExtras = 10, lancadoPor = "João Mecânico"),
                ApontamentoOs(2, 7, "Pedro Eletricista", null, "18/11/2026 08:00", null, 0, null, mantenedorId = 2, lancadoPor = "João Mecânico"),
            ),
        )
        val estoque = EstoqueOs(true, 189.9, listOf(ItemEstoqueOs(5, "TONER IMPRESSORA BROTHER TN-1060", "Brother", 1, 189.9, "João Mecânico", "18/11/2026 09:12")),
            listOf(ProdutoEstoqueOs(1, "TONER IMPRESSORA BROTHER TN-1060", "Brother", 3, 189.9)))
        TemaOee(escuro = true) {
            androidx.compose.foundation.layout.Column(
                androidx.compose.ui.Modifier.padding(16.dp),
                verticalArrangement = androidx.compose.foundation.layout.Arrangement.spacedBy(12.dp),
            ) {
                CartaoApontamentoHoras(d, aberta = true, temApontamentoRodando = false, ocupado = false, comoInicial = 2,
                    aoIniciar = {}, aoEncerrarDeOutro = { _, _ -> }, aoLancar = { _, _, _, _ -> })
                CartaoEstoqueOs(estoque, ocupado = false, aoIncluir = { _, _ -> }, aoRemover = {})
            }
        }
    }

    @Test
    fun botoes_de_midia_em_tela_estreita() = paparazzi.snapshot {
        TemaOee(escuro = true) {
            androidx.compose.foundation.layout.Row(
                androidx.compose.ui.Modifier.width(300.dp).padding(8.dp),
                horizontalArrangement = androidx.compose.foundation.layout.Arrangement.spacedBy(8.dp),
            ) {
                BotaoMidia("Foto", androidx.compose.ui.Modifier.weight(1f), true) {}
                BotaoMidia("Vídeo", androidx.compose.ui.Modifier.weight(1f), true) {}
                BotaoMidia("Galeria", androidx.compose.ui.Modifier.weight(1f), true) {}
            }
        }
    }
}
