package br.com.alumbra.oee.ui

import app.cash.paparazzi.DeviceConfig
import app.cash.paparazzi.Paparazzi
import br.com.alumbra.oee.maquinas.ApontamentoApp
import br.com.alumbra.oee.maquinas.ApontamentoDetalhe
import br.com.alumbra.oee.maquinas.ConteudoPerdas
import br.com.alumbra.oee.maquinas.FormPerda
import br.com.alumbra.oee.maquinas.LinhaPerda
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.background
import androidx.compose.ui.unit.dp
import br.com.alumbra.oee.maquinas.PerdaApp
import br.com.alumbra.oee.maquinas.PerdasOp
import br.com.alumbra.oee.maquinas.ConteudoApontamento
import br.com.alumbra.oee.maquinas.ComponenteCusto
import br.com.alumbra.oee.maquinas.ConteudoDetalhesOp
import br.com.alumbra.oee.maquinas.ContagemIot
import br.com.alumbra.oee.maquinas.CustoOp
import br.com.alumbra.oee.maquinas.DetalhesOp
import br.com.alumbra.oee.maquinas.EmpenhoApp
import br.com.alumbra.oee.maquinas.ItemEstrutura
import br.com.alumbra.oee.maquinas.MovimentoKardex
import br.com.alumbra.oee.maquinas.OpCompleta
import br.com.alumbra.oee.maquinas.OperacaoRoteiro
import br.com.alumbra.oee.maquinas.ConteudoMaquina
import br.com.alumbra.oee.maquinas.ConteudoMaquinas
import br.com.alumbra.oee.maquinas.DetalheMaquina
import br.com.alumbra.oee.maquinas.DialogoCavidades
import br.com.alumbra.oee.maquinas.DialogoMotivo
import br.com.alumbra.oee.maquinas.SeletorOperadorOpcional
import br.com.alumbra.oee.maquinas.HoraProducao
import br.com.alumbra.oee.maquinas.ProducaoApp
import br.com.alumbra.oee.maquinas.LegendaApp
import br.com.alumbra.oee.maquinas.MaquinaResumo
import br.com.alumbra.oee.maquinas.MoldeApp
import br.com.alumbra.oee.maquinas.MoldeConserto
import br.com.alumbra.oee.maquinas.OeeApp
import br.com.alumbra.oee.maquinas.OpDetalhe
import br.com.alumbra.oee.maquinas.OpResumo
import br.com.alumbra.oee.maquinas.OperacaoApp
import org.junit.Rule
import org.junit.Test

/** Capturas da função Máquinas: ./gradlew recordPaparazziDebug */
class CapturasMaquinasTest {

    @get:Rule
    val paparazzi = Paparazzi(deviceConfig = DeviceConfig.PIXEL_5.copy(screenHeight = 2340), maxPercentDifference = 0.1)

    private val agora = 1_763_400_000_000L
    private val produzindo = LegendaApp(1, "1", "Produzindo", "produzindo", "#2e7d32")
    private val semMotivo = LegendaApp(2, "98", "Parada sem motivo", "parada", "#b42318")
    private val quebra = LegendaApp(3, "10", "Quebra de molde", "parada", "#d97706")
    private val motivos = listOf(quebra, LegendaApp(4, "11", "Falta de material", "parada", "#7c3aed"),
        LegendaApp(5, "12", "Manutenção corretiva", "parada", "#be123c"), LegendaApp(6, "13", "Ajuste de processo", "parada", "#0f766e"))
    private val op = OpResumo(1, "06267801001", "PA0910755", "INTERRUPTOR PARALELO 10A", "Andamento", 12000.0, 7350.0, 7412.0)

    private fun iso(msAtras: Long) = java.time.Instant.ofEpochMilli(agora - msAtras).toString()

    private val apontamentos = listOf(
        ApontamentoApp(10, semMotivo, true, "17/11", "14:20:01", null, iso(25 * 60_000), null, 25.0, "06267801001"),
        ApontamentoApp(9, produzindo, false, "17/11", "08:00:00", "14:20:00", iso(6 * 3_600_000 + 45 * 60_000), iso(25 * 60_000 + 1000), 380.0, "06267801001", 2736),
        ApontamentoApp(8, quebra, false, "17/11", "07:10:00", "07:59:59", iso(7 * 3_600_000 + 35 * 60_000), iso(6 * 3_600_000 + 45 * 60_000), 50.0, null),
        ApontamentoApp(7, produzindo, false, "17/11", "06:00:00", "07:09:59", iso(11 * 3_600_000 + 20 * 60_000), iso(7 * 3_600_000 + 35 * 60_000), 70.0, null),
    )

    private fun detalhe(comOp: Boolean, pendente: Boolean) = DetalheMaquina(
        id = 1, codigo = "INJ-01", nome = "Injetora 01", local = "Linha 1 · Planta SBC",
        situacao = "parada", situacaoDesde = "17/11 14:20", legenda = if (pendente) semMotivo else quebra,
        apontamentos = apontamentos, semMotivo = if (pendente) apontamentos.take(1) else emptyList(),
        op = if (comOp) OpDetalhe(op, "01", listOf(
            OperacaoApp("10", "INJETAR TAMPA", "INJ-01", "M001", true),
            OperacaoApp("20", "MONTAGEM", "MON-02", "", false),
        ), listOf(MoldeApp(1, "M001", "MOLDE TAMPA 8 CAV", 8, 6))) else null,
        legendasMotivo = motivos, servidorAgora = "", segundosAtualizacao = 10,
        periodoDe = iso(11 * 3_600_000L + 20 * 60_000), periodoAte = iso(-(4 * 3_600_000L + 41 * 60_000)), periodoRotulo = "Turno de hoje, 17/11 · T1 06:00–12:00 · T2 13:00–18:00 · T3 18:00–22:00",
        producao = ProducaoApp(
            // Meta de cada hora: OP 1 (450/h) até 10:30, OP 2 (300/h) depois; hora 11 (atual) só até agora.
            porHora = listOf(310, 120, 0, 420, 455, 440, 470, 430, 210, 0, 0, 0, 0, 0, 0, 0).mapIndexed { i, p ->
                val meta = when { i < 4 -> 450; i == 4 -> 375; else -> 300 }
                val ateAgora = when { i < 11 -> meta; i == 11 -> 100; else -> null }
                val nivel = ateAgora?.takeIf { it > 0 }?.let { a -> val pct = p.toDouble() / a; if (pct >= .9) "boa" else if (pct >= .5) "media" else "ruim" }
                HoraProducao("%02d:00".format(6 + i), iso((11 * 3_600_000L + 20 * 60_000) - i * 3_600_000L), p, meta, ateAgora, nivel)
            },
            metaTurno = 5175, metaPorHora = true,
            pecasTurno = 2855, cicloMedio = 50, cavidades = 6, pecasPorMinuto = 7.2, metaPorMinuto = 7.5,
            moldeConserto = MoldeConserto("M001", "MOLDE TAMPA 8 CAV", 6, 8),
        ),
        oee = if (pendente) OeeApp(null, 0.93, null, 1.0, "—", "sem") else OeeApp(0.77, 0.93, 0.87, 0.95, "77%", "medio"),
    )

    @Test
    fun lista_de_maquinas() = paparazzi.snapshot {
        TemaOee(escuro = false) {
            ConteudoMaquinas(
                maquinas = listOf(
                    MaquinaResumo(1, "INJ-01", "Injetora 01", "Linha 1 · Planta SBC", "parada", semMotivo, op, 1),
                    MaquinaResumo(2, "INJ-02", "Injetora 02", "Linha 1 · Planta SBC", "produzindo", produzindo, null, 0),
                    MaquinaResumo(3, "INJ-03", "Injetora 03", "Linha 2 · Planta SBC", "produzindo", produzindo, op.copy(numero = "06267901001"), 0),
                    MaquinaResumo(4, "PRE-01", "Prensa 01", "Linha 3 · Planta SBC", "parada", quebra, op.copy(numero = "06268001001"), 0),
                ),
                erro = null, busca = "", aoBuscar = {}, carregando = false, aoVoltar = {}, aoAtualizar = {}, aoAbrir = {},
            )
        }
    }

    @Test
    fun maquina_com_op() = paparazzi.snapshot {
        TemaOee(escuro = false) {
            ConteudoMaquina("Injetora 01", detalhe(comOp = true, pendente = false), null, agora, true, {}, {}, {}, {}, agora = agora)
        }
    }

    private val responsavel = br.com.alumbra.oee.maquinas.OperadorResponsavel(
        12, "Fulano de Tal", eu = true, origem = "automatico", origemRotulo = "Assumiu ao apontar", desde = "06:02", ate = "14:00",
    )

    @Test
    fun maquina_operador_responsavel() = paparazzi.snapshot {
        TemaOee(escuro = false) {
            ConteudoMaquina(
                "Injetora 01",
                detalhe(comOp = true, pendente = false).copy(
                    operadorResponsavel = responsavel, podeIndicarOperador = true, comOperadorResponsavel = true,
                    apontamentos = apontamentos.map { it.copy(operador = "Fulano de Tal") },
                ),
                null, agora, true, {}, {}, {}, {}, agora = agora,
            )
        }
    }

    @Test
    fun lista_de_maquinas_operador() = paparazzi.snapshot {
        TemaOee(escuro = false) {
            ConteudoMaquinas(
                maquinas = listOf(
                    MaquinaResumo(1, "INJ-01", "Injetora 01", "Linha 1 · Planta SBC", "parada", semMotivo, op, 1,
                        operadorResponsavel = responsavel, comOperadorResponsavel = true),
                    MaquinaResumo(2, "INJ-02", "Injetora 02", "Linha 1 · Planta SBC", "produzindo", produzindo, op.copy(numero = "06267901001"), 0,
                        comOperadorResponsavel = true),
                ),
                erro = null, busca = "", aoBuscar = {}, carregando = false, aoVoltar = {}, aoAtualizar = {}, aoAbrir = {},
            )
        }
    }

    @Test
    fun trocar_operador() = paparazzi.snapshot {
        TemaOee(escuro = false) {
            androidx.compose.foundation.layout.Box {
                ConteudoMaquina(
                    "Injetora 01",
                    detalhe(comOp = true, pendente = false).copy(
                        operadorResponsavel = responsavel.copy(eu = false, nome = "Beltrano Souza", origem = "manual", origemRotulo = "Indicado por Ciclano"),
                        podeIndicarOperador = true, comOperadorResponsavel = true,
                    ),
                    null, agora, true, {}, {}, {}, {}, agora = agora,
                )
                br.com.alumbra.oee.maquinas.DialogoOperador(
                    atual = responsavel.copy(usuarioId = 13, eu = false, nome = "Beltrano Souza"),
                    ocupado = false, erro = null,
                    buscar = {
                        listOf(
                            br.com.alumbra.oee.maquinas.OperadorApp(12, "Fulano de Tal", eu = true),
                            br.com.alumbra.oee.maquinas.OperadorApp(13, "Beltrano Souza"),
                            br.com.alumbra.oee.maquinas.OperadorApp(14, "Maria Aparecida"),
                        )
                    },
                    aoIndicar = {}, aoFechar = {},
                )
            }
        }
    }

    @Test
    fun maquina_parada_sem_motivo() = paparazzi.snapshot {
        TemaOee(escuro = false) {
            androidx.compose.foundation.layout.Box {
                ConteudoMaquina("Injetora 01", detalhe(comOp = true, pendente = true), null, agora, true, {}, {}, {}, {}, agora = agora)
                DialogoMotivo(apontamentos.first(), motivos, 1, false, null) { _, _ -> }
            }
        }
    }

    private val operadoresDaBusca = listOf(
        br.com.alumbra.oee.maquinas.OperadorApp(12, "Fulano de Tal", eu = true),
        br.com.alumbra.oee.maquinas.OperadorApp(13, "Beltrano Souza"),
        br.com.alumbra.oee.maquinas.OperadorApp(14, "Maria Aparecida"),
    )

    /** Motivo da parada com o campo opcional "Operador responsável" (vazio = Automático). */
    @Test
    fun motivo_com_operador() = paparazzi.snapshot {
        TemaOee(escuro = false) {
            androidx.compose.foundation.layout.Box {
                ConteudoMaquina(
                    "Injetora 01",
                    detalhe(comOp = true, pendente = true).copy(operadorResponsavel = responsavel, comOperadorResponsavel = true),
                    null, agora, true, {}, {}, {}, {}, agora = agora,
                )
                DialogoMotivo(
                    apontamentos.first(), motivos, 2, false, null,
                    buscarOperadores = { operadoresDaBusca }, operadorAtualId = 12,
                ) { _, _ -> }
            }
        }
    }

    /** Lista do campo opcional (a mesma busca da janela "Trocar operador"), já com um operador escolhido. */
    @Test
    fun escolher_operador_opcional() = paparazzi.snapshot {
        TemaOee(escuro = false) {
            androidx.compose.foundation.layout.Box {
                ConteudoMaquina("Injetora 01", detalhe(comOp = true, pendente = true), null, agora, true, {}, {}, {}, {}, agora = agora)
                br.com.alumbra.oee.maquinas.JanelaMaquina(obrigatorio = false, aoFechar = {}) {
                    androidx.compose.foundation.layout.Column {
                        SeletorOperadorOpcional(
                            buscar = { operadoresDaBusca }, escolhido = operadoresDaBusca[2], atualId = 12,
                            aoEscolher = {}, aoVoltar = {},
                        )
                    }
                }
            }
        }
    }

    /** O campo opcional com um operador escolhido e a informação do operador do apontamento (alterar a OP). */
    @Test
    fun campo_operador_escolhido() = paparazzi.snapshot {
        TemaOee(escuro = false) {
            androidx.compose.foundation.layout.Column(
                androidx.compose.ui.Modifier.background(androidx.compose.material3.MaterialTheme.colorScheme.surface).padding(16.dp),
            ) {
                br.com.alumbra.oee.maquinas.CampoOperadorOpcional(
                    escolhido = operadoresDaBusca[1], habilitado = true, aoEscolher = {}, aoLimpar = {},
                    informacao = "No apontamento: Fulano de Tal",
                )
            }
        }
    }

    @Test
    fun cavidades() = paparazzi.snapshot {
        TemaOee(escuro = false) {
            androidx.compose.foundation.layout.Box {
                ConteudoMaquina("Injetora 01", detalhe(comOp = true, pendente = false), null, agora, true, {}, {}, {}, {}, agora = agora)
                DialogoCavidades(MoldeApp(1, "M001", "MOLDE TAMPA 8 CAV", 8, 6), false, null, {}, {})
            }
        }
    }

    private val detalhesOp = DetalhesOp(
        op = OpCompleta(1, "06267801001", "PA0910755", "INTERRUPTOR PARALELO 10A", "Andamento", "UN", 12000.0, 7350.0, 7200.0, 7412.0,
            0.0, "02/11/2026", "03/11/2026", "20/11/2026", null, "01", "002", "01", "310101", "Firme", null),
        custo = CustoOp(0.4120, 0.3980, 0.4215, 0.059, 3098.0, 0.0, 120.0, listOf(
            ComponenteCusto("MP0001", "POLIPROPILENO NATURAL", "KG", 185.4, 2410.2, 0.3279),
            ComponenteCusto("MP0310", "MASTER BRANCO", "KG", 9.2, 568.0, 0.0773),
        )),
        kardexTotal = 3,
        kardex = listOf(
            MovimentoKardex("17/11/2026", "producao", "Produção", "PR0 · Produção", "PA0910755", "INTERRUPTOR PARALELO 10A", "OP0617", true, 1200.0, "UN", 494.4, 7350.0, 0.4215),
            MovimentoKardex("16/11/2026", "consumo", "Baixa", "RE1 · Requisição", "MP0001", "POLIPROPILENO NATURAL", "000981", false, 32.5, "KG", 422.5, 6150.0, 0.4188),
            MovimentoKardex("14/11/2026", "devolucao", "Devolução", "DE1 · Devolução", "MP0310", "MASTER BRANCO", "000977", true, 1.2, "KG", 74.0, 6150.0, 0.4110),
        ),
        empenhos = listOf(
            EmpenhoApp("MP0001", "POLIPROPILENO NATURAL", "KG", "01", "01", null, "02/11/2026", 300.0, 185.4, 114.6, 0.618),
            EmpenhoApp("MP0310", "MASTER BRANCO", "KG", "02", "01", "L2611", "02/11/2026", 9.0, 9.0, 0.0, 1.0),
        ),
        estrutura = listOf(
            ItemEstrutura("01", "MP0001", "POLIPROPILENO NATURAL", "KG", 0.025, 0.0, false, 300.0, 300.0, false, "15/03/2026", "31/12/2026"),
            ItemEstrutura("02", "MP0310", "MASTER BRANCO", "KG", 0.00075, 0.0, false, 9.0, 9.0, false),
            ItemEstrutura("03", "PI0450", "MOLA INOX", "UN", 1.0, 2.0, false, 12244.9, null, true),
        ),
        estruturaVigencia = "15/03/2026 até 31/12/2026",
        contagemIot = ContagemIot(7412, 1840, 61.8, "17/11 17:19", listOf("INJ-01 Injetora 01" to 6930, "INJ-03 Injetora 03" to 482)),
        roteiro = "01",
        operacoes = listOf(
            OperacaoRoteiro("10", "INJETAR TAMPA", "INJ-01", "Injetora 01", true, null, "M001", "MOLDE TAMPA 8 CAV", 8, 6, "Normal", 0.5, 0.0139, 1.0, 1.0),
            OperacaoRoteiro("20", "MONTAGEM", "MON-02", "Montadora 02", false, null, null, null, null, null, "Normal", 0.0, 0.02, 1.0, 1.0),
        ),
    )

    @Test
    fun detalhes_op_aba_op() = paparazzi.snapshot { TemaOee(escuro = false) { ConteudoDetalhesOp("06267801001", detalhesOp, null, 0, {}, {}, {}) } }

    @Test
    fun detalhes_op_kardex() = paparazzi.snapshot { TemaOee(escuro = false) { ConteudoDetalhesOp("06267801001", detalhesOp, null, 1, {}, {}, {}) } }

    @Test
    fun detalhes_op_empenhos() = paparazzi.snapshot { TemaOee(escuro = false) { ConteudoDetalhesOp("06267801001", detalhesOp, null, 2, {}, {}, {}) } }

    @Test
    fun detalhes_op_engenharia() = paparazzi.snapshot { TemaOee(escuro = false) { ConteudoDetalhesOp("06267801001", detalhesOp, null, 3, {}, {}, {}) } }

    /** Máquina rápida (mais de uma peça por segundo): ciclo em milissegundos e milhares de pç/min sem quebrar o cartão. */
    @Test
    fun maquina_rapida() = paparazzi.snapshot {
        TemaOee(escuro = false) {
            val d = detalhe(comOp = true, pendente = false).copy(
                situacao = "produzindo", legenda = produzindo,
                producao = ProducaoApp(
                    porHora = listOf(720000, 718500, 0, 702300, 719900, 360000, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0).mapIndexed { i, p ->
                        HoraProducao("%02d:00".format(6 + i), iso((11 * 3_600_000L + 20 * 60_000) - i * 3_600_000L), p)
                    },
                    pecasTurno = 3220700, cicloMedio = 0, cicloMedioTexto = "0,040 s", cicloMedioS = 0.04, cavidades = 8,
                    pecasPorMinuto = 12000.0, metaPorMinuto = 11500.0,
                ),
            )
            ConteudoMaquina("Prensa 05", d, null, agora, true, {}, {}, {}, {}, agora = agora)
        }
    }

    @Test
    fun apontamento_detalhe() = paparazzi.snapshot {
        TemaOee(escuro = false) {
            ConteudoApontamento(
                ApontamentoDetalhe(
                    base = apontamentos[1], maquinaId = 1, maquinaNome = "Injetora 01", emAberto = false, op = op,
                    ciclos = 456, cavidades = 6, cicloMedioTexto = "50,0 s", observacao = "[IoT] contador do canal 1",
                    referencia = null, origem = "IoT (automático)", criadoPor = null, criadoEm = "17/11/2026 08:00",
                    atualizadoPor = "Maria Souza", atualizadoEm = "17/11/2026 14:22",
                ),
                null, true, {}, {},
            )
        }
    }

    private val perdas = PerdasOp(1, "06267801001", "PA0910755", 12000.0, 0.0125, 140.0, 1.75, 2, listOf(
        PerdaApp(3, "2026-11-17", 100.0, 1.25, 0.0125, "100 pç · 1,25 kg", "INJ-01 Injetora 01", null, "aplicativo",
            "Maria Souza", "2026-11-17T13:10:00Z", false, null, null, turno = 2, temTurno = true, defeito = "rebarba", defeitoNome = "Rebarba"),
        PerdaApp(2, "2026-11-17", 25.0, 0.3125, 0.0125, "25 pç · 0,3125 kg", "INJ-01 Injetora 01", null, "aplicativo",
            "Maria Souza", "2026-11-17T12:00:00Z", true, "João Lima", "2026-11-17T12:30:00Z", turno = 1, temTurno = true,
            defeito = "marca_extrator", defeitoNome = "Marca de extrator"),
        PerdaApp(1, "2026-11-16", 40.0, 0.5, 0.0125, "40 pç · 0,5 kg", null, "Bolha no canto (antes da lista)", "portal", "Carlos Dias", "2026-11-16T18:00:00Z", false, null, null, turno = null, temTurno = true),
    ))

    @Test
    fun perdas_da_op() = paparazzi.snapshot {
        TemaOee(escuro = false) {
            ConteudoPerdas("06267801001", "Injetora 01", perdas, null, FormPerda(quantidade = "40", peso = "0,5", defeito = "queimada"), {}, null, null, {}, {}, {}, {})
        }
    }

    @Test
    fun perdas_lista() = paparazzi.snapshot {
        TemaOee(escuro = false) {
            androidx.compose.foundation.layout.Column(
                androidx.compose.ui.Modifier.padding(androidx.compose.ui.unit.Dp(16f)),
                verticalArrangement = androidx.compose.foundation.layout.Arrangement.spacedBy(androidx.compose.ui.unit.Dp(12f)),
            ) { perdas.perdas.forEach { LinhaPerda(it) {} } }
        }
    }

    /** Tablet deitado: barras de D, P e Q ao lado do medidor do OEE. */
    @Test
    fun maquina_tablet() {
        paparazzi.unsafeUpdateConfig(deviceConfig = app.cash.paparazzi.DeviceConfig.NEXUS_10)
        paparazzi.snapshot {
            TemaOee(escuro = false) {
                ConteudoMaquina("Injetora 01", detalhe(comOp = true, pendente = false), null, agora, true, {}, {}, {}, {}, agora = agora)
            }
        }
    }
}
