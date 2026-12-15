package br.com.alumbra.oee.os

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

/**
 * Mantenedor ativo abre SS em nome de um Solicitante da unidade; onde ele mesmo não é Solicitante a escolha é
 * obrigatória — a mesma regra do portal (`SolicitantesUnidade::unidadesParaAbrir`).
 */
class SolicitanteEuMesmoTest {

    private val eu = PessoaApp(1, "Mantenedor X")
    private val form = FormularioSs(
        podeSolicitar = true,
        unidades = listOf(Opcao("manutencao", "Manutenção"), Opcao("tecnologia", "Tecnologia")),
        areas = emptyList(), maquinas = emptyList(), tipos = emptyList(), prioridades = emptyList(),
        solicitante = eu,
        unidadesTrocarSolicitante = listOf("manutencao", "tecnologia"),
        unidadesEuMesmo = listOf("tecnologia"),
    )

    @Test
    fun onde_nao_e_solicitante_precisa_escolher_outro() {
        val e = EstadoAbrirSs(form)
        e.escolherUnidade("manutencao")
        assertFalse(e.podeSerEuMesmo)
        assertNull(e.solicitante)
        assertTrue(e.faltas().getValue("solicitante").startsWith("Você não é solicitante"))
        e.escolherSolicitante(PessoaApp(2, "Solicitante Y"))
        assertFalse(e.faltas().containsKey("solicitante"))
    }

    @Test
    fun onde_e_solicitante_volta_a_ser_ele_mesmo() {
        val e = EstadoAbrirSs(form)
        e.escolherUnidade("manutencao")
        e.escolherUnidade("tecnologia")
        assertTrue(e.podeSerEuMesmo)
        assertEquals(1, e.solicitante?.id)
    }

    @Test
    fun portal_antigo_sem_a_lista_aceita_ele_mesmo() {
        val e = EstadoAbrirSs(form.copy(unidadesEuMesmo = null))
        e.escolherUnidade("manutencao")
        assertEquals(1, e.solicitante?.id)
    }
}
