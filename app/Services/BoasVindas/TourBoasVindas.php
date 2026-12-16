<?php

namespace App\Services\BoasVindas;

use App\Models\Usuario;
use App\Services\Cardapio\CardapioSemanal;
use Illuminate\Http\Request;

/**
 * Tour de boas-vindas (pedido do usuário em 12/12/2026: "um wizard ensinando onde são os módulos, onde sair, onde trocar a
 * foto, onde abrir chamado"). Regra ÚNICA de quando aparece e de quais passos mostra; a tela é o partial
 * `layouts.partials.boas-vindas` + public/oee/js/boas-vindas.js (destaque sobre cada parte da tela).
 *
 * Aparece sozinho uma vez para cada pessoa (`usuarios.boas_vindas_em` vazio) e de novo pelo endereço `?tour=1`
 * ("Ver o tour de novo" em Meu perfil). Concluir ou pular grava a data (rota `boas-vindas.concluir`).
 * Passo novo: acrescente aqui (alvo = seletores CSS, o primeiro visível vale; sem alvo visível o cartão fica no centro).
 */
class TourBoasVindas
{
    /** Telas em que o tour nunca abre sozinho (login do app no celular, assinatura de termo, impressão). */
    private const FORA = ['app.entrar*', 'inventario-ti.termos.*', '*.imprimir', 'boas-vindas.*'];

    public function deveMostrar(?Usuario $u, Request $request): bool
    {
        if (! $u || ! $u->ativo || $request->boolean('parcial') || $request->routeIs(self::FORA)) {
            return false;
        }

        return $u->boas_vindas_em === null || $request->query('tour') === '1';
    }

    /** @return list<array{chave: string, titulo: string, texto: list<string>, alvo: list<string>}> */
    public function passos(Usuario $u): array
    {
        $comMenu = $u->temAcesso();
        $link = fn (string $rota) => '.menu-lateral a[href="'.route($rota).'"]';
        $abreSs = $u->pode('os_solicitar') || $u->pode('os_aprovar') || $u->pode('solicitacoes_manutencao') || $u->pode('os_almoxarifado');
        $nome = config('oee.sigla', 'INTRANET');

        $passos = [];
        $passos[] = $this->passo('inicio', 'Boas-vindas, '.($u->primeiroNome() ?: 'tudo bem').'!', [
            "Este é o portal {$nome} da Alumbra: o mural da empresa, o cardápio, os chamados para a Manutenção e a TI, a produção e muito mais, num lugar só.",
            'Em menos de um minuto mostramos onde fica cada coisa. Avance pelos botões ou pelas setas do teclado.',
        ]);

        if ($comMenu) {
            $passos[] = $this->passo('menu', 'Menu dos módulos', [
                'Aqui ficam os módulos que você pode usar. Cada seção (Produção, Ordens de serviço, Portaria…) abre e fecha ao clicar no título.',
                'Você só vê o que o seu perfil libera. No celular, o menu abre pelo botão ☰ no canto de cima.',
            ], ['.menu-lateral nav']);
        } elseif ($u->temMenu()) {
            // Sem perfil (16/12/2026): o menu já aparece, só com os módulos públicos.
            $passos[] = $this->passo('menu', 'Menu dos módulos', [
                'Aqui ficam os módulos que você já pode usar: o Integra e, em Recursos humanos, Aniversariantes, Cardápio, Biblioteca, GRHNET e Igualdade salarial.',
                'Os outros módulos aparecem neste menu assim que o administrador cadastrar o seu perfil. No celular, o menu abre pelo botão ☰ no canto de cima.',
            ], ['.menu-lateral nav']);
        } else {
            $passos[] = $this->passo('menu', 'O seu acesso está sendo liberado', [
                'Por enquanto você já pode usar o Integra, o Cardápio e enviar sugestões.',
                'Os outros módulos aparecem num menu aqui do lado assim que o administrador cadastrar o seu perfil.',
            ]);
        }

        $passos[] = $this->passo('integra', 'Integra: o mural da empresa', [
            'É a página inicial do portal: notícias, comunicados e fotos de toda a empresa.',
            'Curta, comente e acompanhe. As postagens novas chegam no sino.',
        ], [$link('integra.index')]);

        if ($u->pode('cardapio')) {
            $passos[] = $this->passo('cardapio', 'Cardápio da semana', [
                'O cardápio do refeitório fica no menu Recursos humanos › Cardápio (e no atalho no topo do Integra). Lá também estão os Aniversariantes do mês, a Biblioteca e o GRHNET.',
                'Escolha também a sua opção de prato para qualquer dia da semana: cada dia fecha às '.CardapioSemanal::LIGHT_ATE.' do próprio dia.',
            ], [$link('cardapio.index'), '.integra-cardapio']);
        }

        if ($abreSs) {
            $passos[] = $this->passo('chamado', 'Onde abrir um chamado', [
                'Para pedir um serviço à Manutenção, à Tecnologia (TI) ou à Ferramentaria, abra uma Solicitação de Serviço (SS): Ordens de serviço › Solicitações (SS) › Nova solicitação de serviço.',
                'Você acompanha o andamento pela lista e pelo sino e, no fim, avalia o atendimento.',
            ], [$link('os.solicitacoes.index')]);
        } else {
            $passos[] = $this->passo('chamado', 'Onde abrir um chamado', [
                'Os pedidos de serviço para a Manutenção, a Tecnologia (TI) e a Ferramentaria são abertos em Ordens de serviço › Solicitações (SS).',
                'Se esse item ainda não aparece no seu menu, peça ao administrador da sua área o perfil de Solicitante.',
            ]);
        }

        $passos[] = $this->passo('sino', 'Notificações', [
            'O sino avisa o que é com você: chamados, OS para avaliar, postagens, comentários, curtidas e respostas às suas sugestões.',
            'Dentro dele, "Avisar no Windows" mostra os avisos mesmo com o portal minimizado.',
        ], ['[data-notificacoes]']);

        $passos[] = $this->passo('tema', 'Tema claro ou escuro', [
            'Prefere a tela escura? Este botão alterna entre o tema claro e o escuro (fica guardado neste navegador).',
        ], ['[data-alternar-tema]']);

        $passos[] = $this->passo('foto', 'Seu perfil e sua foto', [
            'Clique no seu nome ou na sua foto para abrir Meu perfil.',
            'Em "Foto de perfil" você escolhe uma foto (JPG, PNG ou WEBP). Sem foto, usamos a do Microsoft 365. Lá você também confere os seus dados e acessos.',
        ], ['.topo-usuario']);

        if ($u->pode('sugestoes')) {
            $passos[] = $this->passo('sugestoes', 'Sugestões e melhorias', [
                'Teve uma ideia ou achou um erro? Clique na lâmpada: o formulário já vem com o módulo da tela em que você está.',
                'A equipe lê cada envio e a resposta chega no sino.',
            ], ['[data-tour="sugestoes"]']);
        }

        $passos[] = $this->passo('sair', 'Como sair', [
            'Para sair do portal, clique aqui. Em computador compartilhado, sempre saia ao terminar.',
        ], ['[data-tour="sair"]']);

        $passos[] = $this->passo('fim', 'Pronto!', [
            'Agora é com você. Se quiser rever este tour, ele fica em Meu perfil › "Ver o tour de novo".',
        ]);

        return $passos;
    }

    /** @param  list<string>  $texto  @param  list<string>  $alvo */
    private function passo(string $chave, string $titulo, array $texto, array $alvo = []): array
    {
        return ['chave' => $chave, 'titulo' => $titulo, 'texto' => $texto, 'alvo' => $alvo];
    }
}
