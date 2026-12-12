package br.com.alumbra.oee.perfil

import org.junit.Assert.assertEquals
import org.junit.Test

/** Contas do recorte da foto de perfil (zoom e arraste → pedaço quadrado da imagem). */
class CalculoRecorteTest {

    @Test
    fun sem_zoom_pega_o_quadrado_central_da_foto_em_pe() {
        // 1000 × 2000 num quadro de 500 px: escala 0,5; o quadrado é 1000 × 1000 no meio da altura.
        assertEquals(AreaRecorte(0, 500, 1000), CalculoRecorte.area(1000, 2000, 500f, 1f, 0f, 0f))
    }

    @Test
    fun zoom_de_2x_pega_metade_do_lado() {
        assertEquals(AreaRecorte(250, 750, 500), CalculoRecorte.area(1000, 2000, 500f, 2f, 0f, 0f))
    }

    @Test
    fun arrastar_para_baixo_mostra_o_alto_da_foto() {
        // Escala 0,5: arrastar 250 px na tela = 500 px na foto (para cima).
        assertEquals(AreaRecorte(0, 0, 1000), CalculoRecorte.area(1000, 2000, 500f, 1f, 0f, 250f))
    }

    @Test
    fun arraste_fica_limitado_para_nao_sobrar_vazio() {
        val (dx, dy) = CalculoRecorte.limitar(1000, 2000, 500f, 1f, 300f, 900f)
        assertEquals(0f, dx)
        assertEquals(250f, dy) // (2000 × 0,5 − 500) ÷ 2
    }
}
