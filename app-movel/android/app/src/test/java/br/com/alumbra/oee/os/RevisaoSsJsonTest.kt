package br.com.alumbra.oee.os

import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Test

/** O JSON REAL de GET os/solicitacoes/{id}/revisao (gerado pelo teste do portal) lido pelo app. */
class RevisaoSsJsonTest {
    @Test
    fun le_as_fotos_e_videos_da_ss() {
        val texto = javaClass.classLoader!!.getResource("revisao-ss.json").readText()
        val r = revisaoDe(JSONObject(texto))
        assertEquals(listOf("image/jpeg", "video/mp4"), r.anexos.map { it.mime })
    }
}
