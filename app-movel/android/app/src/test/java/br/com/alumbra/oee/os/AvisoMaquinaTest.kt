package br.com.alumbra.oee.os

import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

/** Avaliar SS no app: a máquina da SS de outra unidade fica (só aviso) — a mesma regra do portal. */
class AvisoMaquinaTest {

    private val injetora = RecursoForm(526, "000526", "INJETORA 31", "manutencao", "90102011135", fixa = true)
    private val form = FormularioSs(
        podeSolicitar = true,
        unidades = listOf(Opcao("tecnologia", "Tecnologia")),
        areas = listOf(AreaForm(3, "TECNOLOGIA", "tecnologia")),
        maquinas = listOf(injetora, RecursoForm(9, "SRV", "Servidor", "tecnologia")),
        tipos = emptyList(), prioridades = emptyList(),
    )

    @Test
    fun maquina_de_outra_unidade_fica_com_aviso() {
        val e = EstadoAbrirSs(form)
        e.escolherUnidade("tecnologia")
        e.area = form.areas.first()
        e.escolherRecurso(injetora)
        assertEquals("A máquina é da unidade Manutenção; a SS será atendida por TECNOLOGIA.", e.avisoMaquina)
        // Trocar a unidade não tira a máquina da SS ("fixa"), e o CC continua o dela.
        e.escolherUnidade("tecnologia")
        assertEquals(526, e.recurso?.id)
        assertEquals("90102011135", e.ccEfetivo)
    }

    @Test
    fun maquina_da_mesma_unidade_sem_aviso() {
        val e = EstadoAbrirSs(form)
        e.escolherUnidade("tecnologia")
        e.area = form.areas.first()
        e.escolherRecurso(form.maquinas[1])
        assertNull(e.avisoMaquina)
    }
}
