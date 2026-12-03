package br.com.alumbra.oee.ui

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.padding
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import app.cash.paparazzi.DeviceConfig
import app.cash.paparazzi.Paparazzi
import br.com.alumbra.oee.maquinas.LinhaPrevisao
import br.com.alumbra.oee.maquinas.PrevisaoTermino
import br.com.alumbra.oee.maquinas.opResumoDe
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Rule
import org.junit.Test

/** Previsão de término da OP no app: capturas (./gradlew recordPaparazziDebug) e a leitura do JSON do portal. */
class CapturasPrevisaoOpTest {

    @get:Rule
    val paparazzi = Paparazzi(deviceConfig = DeviceConfig.PIXEL_5.copy(screenHeight = 900), maxPercentDifference = 0.1)

    private val prevista = PrevisaoTermino("prevista", "Termina em ~2 dias e 5 h", "~2 dias e 5 h", "qui 03/12 às 08:40", "…")
    private val indeterminada = PrevisaoTermino("indeterminada", "Prazo para terminar: indeterminado", null, null,
        "A OP não está vinculada a nenhuma máquina.")

    @Test
    fun estados() = paparazzi.snapshot {
        TemaOee(escuro = false) {
            Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                LinhaPrevisao(prevista)
                LinhaPrevisao(indeterminada)
                LinhaPrevisao(PrevisaoTermino("concluida", "Quantidade atingida", null, null, "Já saíram 500 de 500 peças."))
            }
        }
    }

    @Test
    fun le_a_previsao_do_portal() {
        val op = opResumoDe(JSONObject("""{"id":7,"numero":"00010001001","produto":"PA1","status_rotulo":"Andamento","quantidade":10000,
            "produzido":1000,"quantidade_real":1200,"previsao_termino":{"situacao":"prevista","texto":"Termina em ~22 h 40 min",
            "duracao":"~22 h 40 min","quando":"qui 03/12 às 08:40","detalhe":"Faltam 8.800 pç"}}"""))!!
        assertEquals("~22 h 40 min", op.previsao?.duracao)
        assertEquals("qui 03/12 às 08:40", op.previsao?.quando)
        // Portal antigo (sem o campo): sem previsão, o cartão continua igual.
        assertEquals(null, opResumoDe(JSONObject("""{"id":7,"numero":"1","produto":"PA1","status_rotulo":"A","quantidade":1,"produzido":0}"""))!!.previsao)
    }
}
