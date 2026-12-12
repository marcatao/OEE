package br.com.alumbra.oee.inicio

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Favorite
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.unit.dp
import br.com.alumbra.oee.R
import br.com.alumbra.oee.api.ErroApi
import br.com.alumbra.oee.ui.Aviso
import br.com.alumbra.oee.ui.BarraTopo
import br.com.alumbra.oee.ui.Cartao
import br.com.alumbra.oee.ui.Situacao

/** Postagem do Integra no app (só leitura; curtir e comentar continuam no portal). */
@Composable
fun TelaPostagem(
    repositorio: RepositorioInicio,
    id: Int,
    resumo: PostagemIntegra?,
    aoVoltar: () -> Unit,
    aoPerderAcesso: (String) -> Unit,
) {
    var postagem by remember(id) { mutableStateOf(resumo) }
    var completa by remember(id) { mutableStateOf(false) }
    var erro by remember(id) { mutableStateOf<String?>(null) }
    LaunchedEffect(id) {
        try {
            postagem = repositorio.postagem(id)
            completa = true
        } catch (e: ErroApi) {
            if (e.semAcesso) aoPerderAcesso(e.message ?: "") else erro = e.message
        }
    }
    ConteudoPostagem(postagem, carregando = !completa && erro == null, erro = erro, fonte = repositorio, aoVoltar = aoVoltar)
}

@Composable
fun ConteudoPostagem(
    p: PostagemIntegra?,
    carregando: Boolean,
    erro: String?,
    fonte: FonteImagens?,
    aoVoltar: () -> Unit,
    agora: Long = System.currentTimeMillis(),
) {
    var ampliada by remember { mutableStateOf<Int?>(null) }
    Column(Modifier.fillMaxSize().background(MaterialTheme.colorScheme.background)) {
        BarraTopo("Integra", p?.assunto ?: "Mural da empresa", aoVoltar)
        Column(
            Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp).navigationBarsPadding(),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            if (erro != null) Aviso(erro, Situacao.ERRO)
            if (p == null) {
                if (carregando) Box(Modifier.fillMaxWidth().padding(32.dp), contentAlignment = Alignment.Center) { CircularProgressIndicator() }
                return@Column
            }
            Cartao(preenchimento = androidx.compose.foundation.layout.PaddingValues(0.dp)) {
                Row(Modifier.padding(16.dp), verticalAlignment = Alignment.CenterVertically) {
                    AvatarPessoa(p.autor, p.autorId?.takeIf { p.autorTemFoto }?.let { RepositorioInicio.chaveFoto(it, "integra") }, fonte, 44.dp)
                    Spacer(Modifier.width(12.dp))
                    Column(Modifier.weight(1f)) {
                        Text(p.autor, style = MaterialTheme.typography.titleSmall)
                        Text(tempoRelativo(p.quando, agora), style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                    if (p.fixada) SeloInfo("Fixada")
                }
                p.imagens.forEach { img ->
                    ImagemRemota(
                        RepositorioInicio.chaveImagemIntegra(img), fonte,
                        Modifier.fillMaxWidth().clickable { ampliada = img },
                        descricao = "Imagem da postagem",
                        alturaNatural = true,
                    )
                    Spacer(Modifier.size(2.dp))
                }
                Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Text(p.titulo, style = MaterialTheme.typography.titleLarge)
                    if (p.texto.isNotBlank()) Text(p.texto, style = MaterialTheme.typography.bodyLarge)
                    if (carregando) Text("Carregando o texto completo…", style = MaterialTheme.typography.labelMedium,
                        color = MaterialTheme.colorScheme.onSurfaceVariant)
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Icon(Icons.Filled.Favorite, null, Modifier.size(18.dp), tint = MaterialTheme.colorScheme.error)
                        Spacer(Modifier.width(4.dp))
                        Text("${p.curtidas}", style = MaterialTheme.typography.labelLarge)
                        Spacer(Modifier.width(16.dp))
                        Icon(painterResource(R.drawable.ic_comentario), null, Modifier.size(18.dp), tint = MaterialTheme.colorScheme.onSurfaceVariant)
                        Spacer(Modifier.width(4.dp))
                        Text("${p.comentarios}", style = MaterialTheme.typography.labelLarge)
                        Spacer(Modifier.weight(1f))
                        Text("Curta e comente pelo portal", style = MaterialTheme.typography.labelSmall,
                            color = MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                }
            }
        }
    }
    ampliada?.let { img ->
        var imagem by remember(img) { mutableStateOf<ImageBitmap?>(fonte?.emMemoria(RepositorioInicio.chaveImagemIntegra(img))) }
        LaunchedEffect(img) { if (imagem == null) imagem = fonte?.carregar(RepositorioInicio.chaveImagemIntegra(img)) }
        ImagemTelaCheia(imagem, "Imagem da postagem") { ampliada = null }
    }
}
