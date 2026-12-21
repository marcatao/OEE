package br.com.alumbra.oee.os

import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

/**
 * SS da Ferramentaria no app (0.32.0) — as MESMAS regras do portal (_campos.blade.php e SolicitacaoController::salvar):
 * "O chamado é para" travado em ferramenta/molde do portal (`ferramenta_molde_id`), tipos da unidade, sem Local e o
 * prazo de entrega opcional que nunca fica no passado.
 */
class FerramentariaSsTest {

    private val json = """
        {"pode_solicitar": true,
         "unidades": [{"valor": "manutencao", "rotulo": "Manutenção"}, {"valor": "ferramentaria", "rotulo": "Ferramentaria"}],
         "areas": [{"id": 1, "nome": "Mecânica", "unidade": "manutencao"}, {"id": 2, "nome": "Ferramentaria", "unidade": "ferramentaria"}],
         "maquinas": [], "ferramentas": [{"id": 7, "codigo": "SH4-7", "descricao": "Molde antigo", "unidade": "manutencao"}],
         "ferramentas_molde": [{"id": 7, "codigo": "MD-0142", "descricao": "Molde tampa caixa 4x2", "unidade": "ferramentaria"}],
         "locais": [{"id": 60, "codigo": "SR-01", "nome": "Sala", "unidade": "ambos"}],
         "chamado_para": {"por_unidade": {"manutencao": ["maquina", "ativo", "geral"], "ferramentaria": ["ferramenta"]},
                          "padrao": {"ferramentaria": "ferramenta"}, "sem_risco": []},
         "tipos": [{"valor": "corretiva", "rotulo": "Corretiva"}, {"valor": "preventiva", "rotulo": "Preventiva"}],
         "tipos_por_unidade": {"manutencao": [{"valor": "corretiva", "rotulo": "Corretiva"}, {"valor": "preventiva", "rotulo": "Preventiva"}],
                               "ferramentaria": [{"valor": "corretiva", "rotulo": "Corretiva"}, {"valor": "troca_formacao", "rotulo": "Troca de formação"}, {"valor": "andamento", "rotulo": "Andamento"}]},
         "prazo_entrega": {"unidades": ["ferramentaria"], "hoje": "2026-12-21"},
         "sem_local": ["ferramentaria"],
         "prioridades": [{"valor": "alta", "rotulo": "Alta"}, {"valor": "baixa", "rotulo": "Baixa"}],
         "centros_custo": [{"codigo": "3104", "descricao": "FERRAMENTARIA"}],
         "centro_custo_usuario": "3104",
         "solicitante": {"id": 5, "nome": "Sol"}}
    """.trimIndent()

    private fun estado() = EstadoAbrirSs(formularioDe(JSONObject(json)))

    @Test
    fun ferramentaria_trava_em_ferramenta_molde_com_os_tipos_e_sem_local() {
        val e = estado()
        e.escolherUnidade("ferramentaria")
        assertEquals(listOf(TipoRecurso.FERRAMENTA), e.tiposRecurso)
        assertEquals(TipoRecurso.FERRAMENTA, e.tipoRecurso)
        assertTrue(e.recursoTravado)
        assertEquals("Ferramentaria", e.area?.nome)
        assertEquals(listOf("MD-0142"), e.itensRecurso.map { it.codigo })
        assertEquals(listOf("corretiva", "troca_formacao", "andamento"), e.tipos.map { it.valor })
        assertTrue(e.semLocal)
        assertTrue(e.locais.isEmpty())
        assertTrue(e.temPrazo)

        e.titulo = "Cavidade quebrada"; e.descricao = "Quebrou a cavidade 3"
        assertEquals(setOf("recurso"), e.faltas().keys) // o molde é obrigatório
        e.escolherRecurso(e.itensRecurso.first())
        e.tipo = "troca_formacao"
        assertTrue(e.faltas().isEmpty())
        val c = e.campos()
        assertEquals(listOf("ferramentaria", "ferramenta", "7", null, "troca_formacao", "", "3104"),
            listOf(c["unidade"], c["recurso"], c["ferramenta_molde_id"], c["ferramenta_id"], c["tipo"], c["prazo_entrega"], c["centro_custo"]))
    }

    @Test
    fun prazo_opcional_e_nunca_no_passado() {
        val e = estado()
        e.escolherUnidade("ferramentaria")
        e.escolherRecurso(e.itensRecurso.first())
        e.titulo = "x"; e.descricao = "y"
        e.escolherPrazo("2026-12-20")
        assertEquals("O prazo para entrega não pode ser uma data que já passou.", e.faltas()["prazo_entrega"])
        e.escolherPrazo("2026-12-21")
        assertFalse(e.faltas().containsKey("prazo_entrega"))
        assertEquals("2026-12-21", e.campos()["prazo_entrega"])
        // Outra unidade: sem prazo, tipo da unidade e o campo do prazo não vai.
        e.tipo = "andamento"
        e.escolherUnidade("manutencao")
        assertNull(e.prazoEntrega)
        assertNull(e.campos()["prazo_entrega"])
        assertEquals("corretiva", e.tipo)
        assertFalse(e.recursoTravado)
    }

    @Test
    fun revisao_de_ss_antiga_com_ferramenta_da_sh4_continua_com_ela() {
        val e = estado()
        e.carregar(CamposSs("ferramentaria", 2, "ferramenta", 7, centroCusto = "3104", titulo = "t", tipo = "corretiva",
            prioridade = "baixa", maquinaParada = false, riscoIntegridade = false, descricao = "d", solicitante = null,
            prazoEntrega = "2026-12-01", ferramentaSh4 = true), "SH4-7 · Molde antigo")
        val c = e.campos()
        assertEquals("7", c["ferramenta_id"])
        assertNull(c["ferramenta_molde_id"])
        // O prazo que a SS já tinha (no passado) continua aceito.
        assertFalse(e.faltas().containsKey("prazo_entrega"))
        assertEquals("2026-12-01", c["prazo_entrega"])
    }
}
