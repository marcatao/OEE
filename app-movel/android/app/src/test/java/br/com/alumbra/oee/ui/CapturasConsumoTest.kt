package br.com.alumbra.oee.ui

import app.cash.paparazzi.DeviceConfig
import app.cash.paparazzi.Paparazzi
import br.com.alumbra.oee.maquinas.ApontamentoConsumo
import br.com.alumbra.oee.maquinas.ConteudoConsumo
import br.com.alumbra.oee.maquinas.FormProdutoConsumo
import br.com.alumbra.oee.maquinas.ItemConsumo
import br.com.alumbra.oee.maquinas.PainelConsumo
import br.com.alumbra.oee.maquinas.ProdutoConsumo
import br.com.alumbra.oee.maquinas.ResumoConsumo
import br.com.alumbra.oee.maquinas.numeroConsumo
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test

/** Capturas do "Apontar consumo" (./gradlew recordPaparazziDebug) e as contas do formulário. */
class CapturasConsumoTest {

    @get:Rule
    val paparazzi = Paparazzi(deviceConfig = DeviceConfig.PIXEL_5.copy(screenHeight = 2600), maxPercentDifference = 0.1)

    private val agora = 1_763_400_000_000L

    private val painel = PainelConsumo(
        maquinaId = 1, maquinaNome = "INJ-01 Injetora 01", opId = 7, opNumero = "06267801001", opProduto = "PA0910755",
        responsavel = "Maria Aparecida Souza", turnoAgora = 2,
        produtos = listOf(
            ProdutoConsumo("MP0001", "POLIPROPILENO HOMOPOLIMERO H503", "KG", 120.0, 64.5),
            ProdutoConsumo("MB0042", "MASTERBATCH AZUL 2%", "KG", 3.0, 1.2),
        ),
        resumo = listOf(
            ResumoConsumo("MP0001", "POLIPROPILENO HOMOPOLIMERO H503", "KG", 30.0, 20.0, 0.0, 50.0, 2.0, 1.5, 4.0, 42.5, 2),
            ResumoConsumo("MB0042", "MASTERBATCH AZUL 2%", "KG", 0.0, 0.8, 0.0, 0.8, 0.0, 0.0, 0.0, 0.8, 1),
        ),
        apontamentos = listOf(
            ApontamentoConsumo(
                3, "2026-11-17T19:40:00+00:00", 2, "Lote novo", "Maria Aparecida Souza", false, null, null,
                listOf(ItemConsumo("MP0001", "POLIPROPILENO HOMOPOLIMERO H503", 10.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 10.0)),
                editadoPor = "Maria Aparecida Souza", editadoEm = "2026-11-17T19:45:00+00:00",
            ),
            ApontamentoConsumo(
                2, "2026-11-17T18:10:00+00:00", 2, null, "Maria Aparecida Souza", false, null, null,
                listOf(
                    ItemConsumo("MP0001", "POLIPROPILENO HOMOPOLIMERO H503", 20.0, 0.0, 0.0, 0.0, 2.0, 1.5, 4.0, 20.0),
                    ItemConsumo("MB0042", "MASTERBATCH AZUL 2%", 0.0, 0.8, 0.0, 0.0, 0.0, 0.0, 0.0, 0.8),
                ),
                statusProtheus = "aprovado", statusTexto = "Aprovado para o Protheus", aprovadoPor = "Carlos Lima", editavel = false,
            ),
            ApontamentoConsumo(
                1, "2026-11-17T13:00:00+00:00", 1, "Troca de lote", "João Pedro", true, "Maria Aparecida Souza", "2026-11-17T13:20:00+00:00",
                listOf(ItemConsumo("MP0001", "POLIPROPILENO HOMOPOLIMERO H503", 25.5, 1.0, 0.5, 3.0, 0.0, 0.0, 0.0, 30.0)),
            ),
        ),
    )

    private val form = mapOf("MP0001" to FormProdutoConsumo(material = "25,5", master = "1", aditivo = "0,5", moido = "3", descarte = "2"))

    private fun tela(aba: Int, escuro: Boolean = false, editando: ApontamentoConsumo? = null) = paparazzi.snapshot {
        TemaOee(escuro = escuro) {
            ConteudoConsumo(
                maquinaNome = "INJ-01 Injetora 01", dados = painel, erro = null, form = form, observacao = "", aba = aba,
                aoMudarAba = {}, aoMudarProduto = { _, _ -> }, aoMudarObservacao = {}, erroAcao = null, aviso = null,
                aoGravar = {}, aoExcluir = {}, aoVoltar = {}, aoAtualizar = {}, agora = agora, editando = editando,
            )
        }
    }

    @Test
    fun apontar() = tela(0)

    @Test
    fun apontar_escuro() = tela(0, escuro = true)

    @Test
    fun resumo() = tela(1)

    @Test
    fun historico() = tela(2)

    @Test
    fun editando() = tela(0, editando = painel.apontamentos.first())

    @Test
    fun contas_do_formulario() {
        val f = form.getValue("MP0001")
        assertEquals(30.0, f.consumoTurno, 0.0001)
        assertEquals(2.0, f.saidas, 0.0001)
        assertEquals(1234.5, numeroConsumo("1.234,5")!!, 0.0001)
        assertTrue(FormProdutoConsumo().vazio)
    }
}
