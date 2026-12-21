package br.com.alumbra.oee.ui

import androidx.compose.foundation.layout.Column
import app.cash.paparazzi.DeviceConfig
import app.cash.paparazzi.Paparazzi
import br.com.alumbra.oee.os.AreaForm
import br.com.alumbra.oee.os.ConteudoAbrirSs
import br.com.alumbra.oee.os.EstadoAbrirSs
import br.com.alumbra.oee.os.FormularioSs
import br.com.alumbra.oee.os.Opcao
import br.com.alumbra.oee.os.PessoaApp
import br.com.alumbra.oee.os.RecursoForm
import br.com.alumbra.oee.os.TipoRecurso
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test

/** Formulário de abertura da SS: capturas (./gradlew recordPaparazziDebug) e as regras do [EstadoAbrirSs]. */
class CapturasAbrirSsTest {

    @get:Rule
    val paparazzi = Paparazzi(deviceConfig = DeviceConfig.PIXEL_5.copy(screenHeight = 4200), maxPercentDifference = 0.1)

    private val joao = PessoaApp(5, "João Mecânico", "Manutenção", "1001")

    private fun form(unidades: List<String> = listOf("manutencao")) = FormularioSs(
        podeSolicitar = true,
        unidades = unidades.map { Opcao(it, mapOf("manutencao" to "Manutenção", "tecnologia" to "Tecnologia")[it] ?: it) },
        areas = listOf(AreaForm(1, "Mecânica", "manutencao"), AreaForm(2, "Elétrica", "manutencao"), AreaForm(3, "Suporte de TI", "tecnologia")),
        maquinas = listOf(RecursoForm(10, "INJ-01", "Injetora 01", "manutencao", "1001"), RecursoForm(11, "PR-02", "Prensa 02", "manutencao", null)),
        ativos = listOf(RecursoForm(20, "AC-01", "Ar-condicionado sala de reunião", "manutencao", "3003", "Ar-condicionado · Prédio 2")),
        ferramentas = listOf(RecursoForm(30, "MOL-7", "Molde tampa 7", "manutencao")),
        itensTi = listOf(RecursoForm(40, "NB-12", "Notebook Dell", "tecnologia", "3003", "Está com você")),
        componentes = listOf(RecursoForm(50, "CDT01", "CONTROLADOR DE TEMPERATURA", "manutencao", null, "hoje em 1010 INJ26-INJETORA 26"),
            RecursoForm(51, "RED01", "REDUTOR", "manutencao", null, "avulso")),
        locais = listOf(RecursoForm(60, "BAN-RH", "Banheiro do RH", "manutencao", "2002", "Banheiro · Prédio administrativo"),
            RecursoForm(61, "SR-01", "Sala de reunião", "ambos", null, "Sala de reunião")),
        recursos = mapOf("ativo" to listOf("manutencao"), "ferramenta" to listOf("manutencao", "ferramentaria"), "item_ti" to listOf("tecnologia")),
        tipos = listOf(Opcao("corretiva", "Corretiva"), Opcao("melhoria", "Melhoria"), Opcao("preventiva", "Preventiva")),
        prioridades = listOf(Opcao("alta", "Alta"), Opcao("baixa", "Baixa")),
        sugestoes = listOf("Vazamento de óleo", "Troca de lâmpada", "Ar-condicionado não gela"),
        centrosCusto = listOf(Opcao("1001", "1001 — INJECAO"), Opcao("2002", "2002 — RH"), Opcao("3003", "3003 — ADMINISTRATIVO")),
        centroCustoUsuario = "1001",
        solicitante = joao,
    )

    @Test
    fun formulario_vazio_com_avisos() = paparazzi.snapshot {
        val e = EstadoAbrirSs(form(listOf("manutencao", "tecnologia"))).apply { mostrarFaltas = true }
        TemaOee(escuro = false) { Column { ConteudoAbrirSs(e, null, false, null, null, null, { emptyList() }, {}, {}, {}, {}) } }
    }

    @Test
    fun formulario_preenchido_escuro() = paparazzi.snapshot {
        val e = EstadoAbrirSs(form()).apply {
            area = areas.first()
            escolherRecurso(form.maquinas.first())
            escolherLocal(locais.first())
            titulo = "Vazamento de óleo"
            descricao = "Vazamento forte no cilindro de fechamento desde o início do turno."
            prioridade = "alta"
            maquinaParada = true
        }
        TemaOee(escuro = true) { Column { ConteudoAbrirSs(e, null, true, 0.42f, null, null, { emptyList() }, {}, {}, {}, {}) } }
    }

    /** SS da Ferramentaria (0.32.0): ferramenta/molde travado, tipos da unidade, sem Local e o passo do prazo. */
    @Test
    fun formulario_ferramentaria() = paparazzi.snapshot {
        val f = form(listOf("ferramentaria")).copy(
            unidades = listOf(Opcao("ferramentaria", "Ferramentaria")),
            areas = listOf(AreaForm(4, "Ferramentaria", "ferramentaria")),
            ferramentasMolde = listOf(RecursoForm(70, "MD-0142", "Molde tampa caixa 4x2", "ferramentaria")),
            chamadoPara = br.com.alumbra.oee.os.ChamadoPara(mapOf("ferramentaria" to listOf("ferramenta")), mapOf("ferramentaria" to "ferramenta"), emptyList()),
            tiposPorUnidade = mapOf("ferramentaria" to listOf(Opcao("corretiva", "Corretiva"), Opcao("troca_formacao", "Troca de formação"), Opcao("andamento", "Andamento"))),
            unidadesPrazo = listOf("ferramentaria"), hoje = "2026-12-21", unidadesSemLocal = listOf("ferramentaria"),
        )
        val e = EstadoAbrirSs(f).apply {
            escolherRecurso(itensRecurso.first())
            titulo = "Cavidade quebrada"
            descricao = "Quebrou a cavidade 3 do molde."
            tipo = "troca_formacao"
            escolherPrazo("2026-12-28")
        }
        TemaOee(escuro = false) { Column { ConteudoAbrirSs(e, null, false, null, null, null, { emptyList() }, {}, {}, {}, {}) } }
    }

    @Test
    fun regras_do_formulario() {
        // Uma unidade só: já vem escolhida; duas áreas: o usuário escolhe.
        val e = EstadoAbrirSs(form())
        assertEquals("manutencao", e.unidade)
        assertNull(e.area)
        assertEquals(listOf(TipoRecurso.MAQUINA, TipoRecurso.ATIVO, TipoRecurso.FERRAMENTA), e.tiposRecurso)
        assertEquals("1001", e.ccEfetivo) // CC do solicitante
        // Máquina com CC: travado no dela.
        e.escolherRecurso(e.form.maquinas.first())
        assertEquals("1001", e.ccTravado)
        // Componente: todos da unidade, com ou sem a máquina; sai ao trocar para outro recurso; sempre enviado.
        assertEquals(listOf(50, 51), e.componentes.map { it.id })
        e.escolherComponente(e.componentes.first())
        assertEquals("50", e.campos()["componente_id"])
        e.escolherRecurso(null)
        assertEquals("50", e.campos()["componente_id"])
        // Ativo com CC: vira a sugestão (pode trocar).
        e.escolherTipoRecurso(TipoRecurso.ATIVO)
        assertNull(e.recurso)
        e.escolherRecurso(e.form.ativos.first())
        assertEquals("3003", e.ccEfetivo)
        e.escolherCentroCusto("1001")
        assertEquals("1001", e.ccEfetivo)
        // Faltam área, título e descrição; os campos enviados têm os nomes do portal.
        assertEquals(setOf("area", "titulo", "descricao"), e.faltas().keys)
        e.area = e.areas.first(); e.titulo = "Ar não gela"; e.descricao = "Sala de reunião"
        assertTrue(e.faltas().isEmpty())
        val c = e.campos()
        assertEquals("20", c["ativo_manutencao_id"])
        assertNull(e.componente)
        assertEquals("", c["componente_id"])
        assertNull(c["maquina_id"])
        assertEquals(listOf("5", "1001", "0", "0", "baixa", "corretiva"),
            listOf(c["solicitante_id"], c["centro_custo"], c["maquina_parada"], c["risco_integridade"], c["prioridade"], c["tipo"]))

        // Trocar para a Tecnologia: só área de TI (vem escolhida), item de TI disponível, ativo some.
        val t = EstadoAbrirSs(form(listOf("manutencao", "tecnologia")))
        assertNull(t.unidade)
        t.escolherUnidade("tecnologia")
        assertEquals("Suporte de TI", t.area?.nome)
        assertEquals(listOf(TipoRecurso.MAQUINA, TipoRecurso.ITEM_TI), t.tiposRecurso)
        assertTrue(t.form.itensDe(TipoRecurso.MAQUINA, "tecnologia").isEmpty())
        // Outro solicitante: o CC sugerido passa a ser o dele.
        t.escolherSolicitante(PessoaApp(9, "Ana Souza", "Administrativo", "3003"))
        assertEquals("3003", t.ccEfetivo)
    }

    @Test
    fun regras_do_chamado_para() {
        // Portal novo (0.27.0+): opções de cada unidade, Tecnologia começa no item de TI e sem "risco à integridade".
        val cp = br.com.alumbra.oee.os.ChamadoPara(
            porUnidade = mapOf("manutencao" to listOf("maquina", "ativo", "geral"), "tecnologia" to listOf("item_ti", "geral")),
            padrao = mapOf("tecnologia" to "item_ti"), semRisco = listOf("tecnologia"),
        )
        val e = EstadoAbrirSs(form(listOf("manutencao", "tecnologia")).copy(chamadoPara = cp))
        assertNull(e.tipoRecurso)
        e.escolherUnidade("manutencao")
        assertEquals(listOf(TipoRecurso.MAQUINA, TipoRecurso.ATIVO, TipoRecurso.GERAL), e.tiposRecurso)
        assertNull(e.tipoRecurso) // vazio e obrigatório
        e.area = e.areas.first(); e.titulo = "x"; e.descricao = "y"
        assertEquals(setOf("tipo_recurso"), e.faltas().keys)
        // Máquina / componentes sem máquina nem componente: falta.
        e.escolherTipoRecurso(TipoRecurso.MAQUINA)
        assertEquals(setOf("recurso"), e.faltas().keys)
        e.escolherComponente(e.componentes.first())
        assertTrue(e.faltas().isEmpty())
        assertEquals("maquina", e.campos()["recurso"])
        // Serviço geral: só local + CC; nada de máquina/componente.
        e.escolherTipoRecurso(TipoRecurso.GERAL)
        assertTrue(e.faltas().isEmpty())
        val c = e.campos()
        assertEquals(listOf("geral", "", null), listOf(c["recurso"], c["componente_id"], c["maquina_id"]))
        // Tecnologia (vindo de "Máquina", que não existe lá): item de TI já escolhido como tipo, sem risco.
        e.escolherTipoRecurso(TipoRecurso.MAQUINA)
        e.riscoIntegridade = true
        e.escolherUnidade("tecnologia")
        assertEquals(TipoRecurso.ITEM_TI, e.tipoRecurso)
        assertEquals(listOf(TipoRecurso.ITEM_TI, TipoRecurso.GERAL), e.tiposRecurso)
        assertTrue(e.semRisco)
        assertEquals("0", e.campos()["risco_integridade"])
        assertTrue("recurso" in e.faltas().keys)
    }

    @Test
    fun regras_do_local() {
        val e = EstadoAbrirSs(form())
        // Padrão: sem local específico (enviado vazio); só os locais da unidade e os de "Todas".
        assertNull(e.local)
        assertEquals("", e.campos()["local_id"])
        assertEquals(listOf(60, 61), e.locais.map { it.id })
        // Só o local: o CC do local vira a sugestão.
        e.escolherLocal(e.locais.first())
        assertEquals("2002", e.ccEfetivo)
        assertEquals("60", e.campos()["local_id"])
        // Máquina + local: o CC fica o da máquina (travado) e o local continua.
        e.escolherRecurso(e.form.maquinas.first())
        assertEquals("1001", e.ccEfetivo)
        assertEquals("60", e.campos()["local_id"])
        // Ativo com CC + local: vale o do ativo.
        e.escolherTipoRecurso(TipoRecurso.ATIVO)
        e.escolherRecurso(e.form.ativos.first())
        e.escolherLocal(e.locais.last())
        assertEquals("3003", e.ccEfetivo)
        // Trocar para uma unidade sem aquele local: ele sai.
        val t = EstadoAbrirSs(form(listOf("manutencao", "tecnologia")))
        t.escolherUnidade("manutencao")
        t.escolherLocal(t.locais.first())
        t.escolherUnidade("tecnologia")
        assertNull(t.local)
        assertEquals(listOf(61), t.locais.map { it.id })
    }
}
