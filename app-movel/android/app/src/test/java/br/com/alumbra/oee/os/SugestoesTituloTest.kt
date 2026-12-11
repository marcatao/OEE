package br.com.alumbra.oee.os

import org.junit.Assert.assertEquals
import org.junit.Test

/** Sugestões do título da SS no app: a mesma regra do portal (SugestaoDescricao::escolher). */
class SugestoesTituloTest {

    private val form = FormularioSs(
        podeSolicitar = true, unidades = emptyList(), areas = emptyList(), maquinas = emptyList(),
        tipos = emptyList(), prioridades = emptyList(),
        sugestoesDetalhe = listOf(
            SugestaoTitulo("Vazamento de óleo", "manutencao", null, null),
            SugestaoTitulo("Computador inoperante", "tecnologia", null, null),
            SugestaoTitulo("Limpeza geral", "ambos", null, null),
            SugestaoTitulo("Abastecer óleo", "manutencao", 25, null),
            SugestaoTitulo("VAZAMENTO DE ÓLEO", "manutencao", 25, null),
            SugestaoTitulo("Piso quebrado", "manutencao", null, 7),
        ),
    )

    @Test
    fun sem_unidade_nao_mostra_nada() = assertEquals(emptyList<String>(), form.sugestoesPara(null, null, null))

    @Test
    fun manutencao_sem_as_de_ti() =
        assertEquals(listOf("Vazamento de óleo", "Limpeza geral"), form.sugestoesPara("manutencao", null, null))

    @Test
    fun maquina_e_local_primeiro_sem_repetir_texto() {
        assertEquals(listOf("Abastecer óleo", "VAZAMENTO DE ÓLEO", "Limpeza geral"), form.sugestoesPara("manutencao", 25, null))
        assertEquals(listOf("Piso quebrado", "Vazamento de óleo", "Limpeza geral"), form.sugestoesPara("manutencao", null, 7))
    }
}
