package br.com.alumbra.oee.ui

import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.padding
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import app.cash.paparazzi.DeviceConfig
import app.cash.paparazzi.Paparazzi
import br.com.alumbra.oee.os.AnexoRemoto
import br.com.alumbra.oee.os.CartaoMantenedores
import br.com.alumbra.oee.os.ConteudoAvaliarSs
import br.com.alumbra.oee.os.EstadoAbrirSs
import br.com.alumbra.oee.os.MantenedorOs
import br.com.alumbra.oee.os.MantenedorRevisao
import br.com.alumbra.oee.os.OsApp
import br.com.alumbra.oee.os.TipoRecurso
import br.com.alumbra.oee.os.revisaoDe
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test

/** "Avaliar SS" e mantenedores da OS: capturas (./gradlew recordPaparazziDebug) e a leitura da revisão vinda do portal. */
class CapturasAvaliarSsTest {

    @get:Rule
    val paparazzi = Paparazzi(deviceConfig = DeviceConfig.PIXEL_5.copy(screenHeight = 6400), maxPercentDifference = 0.1)

    private val json = JSONObject(
        """
        {"ss": {"id": 12, "numero": "000123", "titulo": "Vazamento de óleo", "descricao": "Vazamento forte no cilindro de fechamento.",
          "status_rotulo": "Aguardando análise", "prioridade_rotulo": "Alta", "tipo": "Corretiva", "maquina": "INJ-01 · Injetora 01",
          "maquina_parada": true, "area": "Mecânica", "solicitante": "Ana Souza", "aberta_em": "03/12/2026 14:05",
          "unidade": "manutencao", "area_executante_id": 1, "recurso": {"tipo": "maquina", "id": 10}, "centro_custo": "1001",
          "tipo_valor": "corretiva", "prioridade_valor": "alta", "risco_integridade": false, "pendente": true,
          "solicitante_pessoa": {"id": 5, "nome": "Ana Souza", "setor": "Injeção", "centro_custo": "1001", "foto": false}},
         "formulario": {"pode_solicitar": true, "unidades": [{"valor": "manutencao", "rotulo": "Manutenção"}],
          "areas": [{"id": 1, "nome": "Mecânica", "unidade": "manutencao"}, {"id": 2, "nome": "Elétrica", "unidade": "manutencao"}],
          "maquinas": [{"id": 10, "codigo": "INJ-01", "nome": "Injetora 01", "unidade": "manutencao", "centro_custo": "1001"}],
          "recursos": {"ativo": ["manutencao"]}, "ativos": [], "ferramentas": [], "itens_ti": [],
          "tipos": [{"valor": "corretiva", "rotulo": "Corretiva"}, {"valor": "melhoria", "rotulo": "Melhoria"}],
          "prioridades": [{"valor": "alta", "rotulo": "Alta"}, {"valor": "baixa", "rotulo": "Baixa"}],
          "centros_custo": [{"codigo": "1001", "descricao": "INJECAO"}], "solicitante": null},
         "anexos": [{"id": 1, "nome": "foto.jpg", "mime": "image/jpeg", "video": false, "tamanho_texto": "320 KB"},
                    {"id": 2, "nome": "video.mp4", "mime": "video/mp4", "video": true, "tamanho_texto": "4,2 MB"}],
         "mantenedores": [{"id": 3, "nome": "João Mecânico", "eu": true}, {"id": 4, "nome": "Pedro Eletricista", "eu": false}],
         "meu_mantenedor_id": 3}
        """.trimIndent(),
    )

    @Test
    fun avaliar_ss() = paparazzi.snapshot {
        val r = revisaoDe(json)
        val e = EstadoAbrirSs(r.form).apply { carregar(r.campos, r.ss.maquina) }
        TemaOee(escuro = false) {
            Column {
                ConteudoAvaliarSs(r, e, mutableStateListOf(3), "", {}, null, false, { null }, { _, _ -> }, null, {}, {}, aoSalvar = {})
            }
        }
    }

    @Test
    fun mantenedores_da_os() = paparazzi.snapshot {
        val os = OsApp(7, "000045", "Vazamento", "em_execucao", "Em execução", "Alta", null, false, null, null, null, null, null,
            podeExecutar = true,
            mantenedores = listOf(MantenedorOs(3, "João Mecânico", principal = true, apontando = true), MantenedorOs(4, "Pedro Eletricista", podeRemover = true)),
            impedimentosConcluir = listOf("Pedro Eletricista está na OS sem apontamento: remova-o da OS ou peça para ele apontar as horas."))
        TemaOee(escuro = true) { Column(Modifier.padding(16.dp)) { CartaoMantenedores(os, false, {}, {}) } }
    }

    @Test
    fun revisao_carrega_os_campos_da_ss() {
        val r = revisaoDe(json)
        assertEquals(listOf(MantenedorRevisao(3, "João Mecânico", true), MantenedorRevisao(4, "Pedro Eletricista", false)), r.mantenedores)
        assertEquals(3, r.meuMantenedorId)
        assertEquals(listOf(true), r.anexos.filter { it.video }.map { it.video })
        assertEquals(AnexoRemoto(1, "foto.jpg", "image/jpeg", false, "320 KB"), r.anexos.first())
        val e = EstadoAbrirSs(r.form).apply { carregar(r.campos, r.ss.maquina) }
        assertEquals("Mecânica", e.area?.nome)
        assertEquals(TipoRecurso.MAQUINA, e.tipoRecurso)
        assertEquals(10, e.recurso?.id)
        assertEquals("1001", e.ccEfetivo)
        assertEquals("Ana Souza", e.solicitante?.nome)
        assertTrue(e.maquinaParada)
        assertTrue(e.faltas().isEmpty())
        // Campos enviados ao aprovar: os nomes do portal.
        val c = e.campos()
        assertEquals(listOf("manutencao", "1", "10", "alta", "1"), listOf(c["unidade"], c["area_executante_id"], c["maquina_id"], c["prioridade"], c["maquina_parada"]))
        // Recurso fora da lista do aprovador: entra com o texto da SS (não some).
        val fora = EstadoAbrirSs(r.form).apply { carregar(r.campos.copy(recursoId = 99), "PR-09 · Prensa 09") }
        assertEquals("PR-09", fora.recurso?.codigo)
        assertNull(EstadoAbrirSs(r.form).apply { carregar(r.campos.copy(recursoId = null)) }.recurso)
    }
}
