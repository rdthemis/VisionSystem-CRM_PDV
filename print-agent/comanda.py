"""
comanda.py — monta o buffer ESC/POS da comanda, no mesmo layout que o
backend/ComandaBuilder.php e backend/BematechPrinter.php já usavam quando
o backend rodava localmente na loja.

Isso é uma reimplementação em Python (não importa PHP nenhum) porque o
agente roda sozinho no PC da loja, sem depender do backend na nuvem para
nada além de buscar os pedidos pendentes em /impressao/pendentes.

Compatível com: Bematech MP-4200 TH, MP-100S TH, MP-2800 TH, MP-2500 TH e
similares (comandos ESC/POS padrão).
"""

from __future__ import annotations

from dataclasses import dataclass
import textwrap
from datetime import datetime


# ── Comandos ESC/POS (idênticos aos de BematechPrinter.php) ────────────
ESC = "\x1B"
GS = "\x1D"
LF = "\x0A"

INIT = ESC + "@"

ALIGN_LEFT = ESC + "\x61\x00"
ALIGN_CENTER = ESC + "\x61\x01"
ALIGN_RIGHT = ESC + "\x61\x02"

BOLD_ON = ESC + "\x45\x01"
BOLD_OFF = ESC + "\x45\x00"
NORMAL = ESC + "\x21\x00"
#Fonte normal com espaçamento maior entre as letras
NORMAL_LARG = ESC + "\x20\x07"
#Duplo (Largura + Altura 2x)
DUPLO = ESC + "\x21\x11"
#Largura Duplo (Largura 2x)
LARG_DUPLO = ESC + "\x21\x10"
# Negrito + altura dupla num único comando (ver nota em BematechPrinter.php:
# dois comandos separados fazia o negrito "vazar" pro texto seguinte).
BOLD_DOUBLE_H_ON = ESC + "\x21\x18"

UNDERLINE_ON = ESC + "\x2D\x01"
UNDERLINE_OFF = ESC + "\x2D\x00"
INVERT_ON = GS + "\x42\x01"
INVERT_OFF = GS + "\x42\x00"

LINE_SPACING_TIGHT = ESC + "\x33\x10"
LINE_SPACING_DEFAULT = ESC + "\x32"

# Comandos nativos Bematech (ESC/BEMA)
CUT_PARTIAL = ESC + "\x6D"  # ESC m (Corte parcial)
CUT_FULL = ESC + "\x77"     # ESC w (Corte total)

#Comandos Epson
#CUT_PARTIAL = GS + "\x56\x01"
#CUT_FULL = GS + "\x56\x00"

BEEP = ESC + "\x28\x41\x04\x00\x01\x64\x03\x0A"

# Codepage padrão da Bematech (mesmo valor usado no PHP: mb_convert_encoding(..., 'CP850'))
CODEPAGE = "cp850"


def _encode(text: str) -> bytes:
    """Codifica para CP850; caracteres sem equivalente viram '?' em vez de quebrar a impressão."""
    return text.encode(CODEPAGE, errors="replace")


class ComandaPrinterBuffer:
    """Monta o buffer de bytes ESC/POS. Equivalente a BematechPrinter.php."""

    def __init__(self, columns: int = 48):
        self.columns = columns
        self.buffer = bytearray()
        self._align = ALIGN_LEFT

    # -- formatação ------------------------------------------------------
    def raw(self, cmd: str) -> "ComandaPrinterBuffer":
        self.buffer += cmd.encode("latin-1")
        return self

    def initialize(self):
        return self.raw(INIT)

    def feed(self, lines: int = 1):
        self.buffer += (LF * lines).encode("latin-1")
        return self

    def align_left(self):
        self._align = ALIGN_LEFT
        return self.raw(ALIGN_LEFT)

    def align_center(self):
        self._align = ALIGN_CENTER
        return self.raw(ALIGN_CENTER)

    def bold(self, on: bool = True):
        return self.raw(BOLD_ON if on else BOLD_OFF)

    def bold_double_height(self):
        return self.raw(BOLD_DOUBLE_H_ON)

    def normal(self):
        return self.raw(NORMAL)
   
    def normal_larg(self):
        return self.raw(NORMAL_LARG)
    
    def duplo(self):
        return self.raw(DUPLO)
    
    def larg_duplo(self):
        return self.raw(LARG_DUPLO)

    def tight_spacing(self):
        return self.raw(LINE_SPACING_TIGHT)

    def default_spacing(self):
        return self.raw(LINE_SPACING_DEFAULT)

    def cut(self, partial: bool = True):
        self.feed(4)
        # Comando nativo Bematech (ESC/BEMA)
        return self.raw(CUT_PARTIAL if partial else CUT_FULL)

    # -- conteúdo ---------------------------------------------------------
    def text(self, value: str):
        self.buffer += _encode(value)
        return self

    def line(self, value: str = ""):
        self.buffer += _encode(value)
        self.buffer += LF.encode("latin-1")
        self.buffer += self._align.encode("latin-1")
        return self

    def separator(self, char: str = "-"):
        return self.line(char * self.columns)

    def double_separator(self):
        return self.separator("=")

    def two_columns(self, left: str, right: str, fill: str = " "):
        space = self.columns - len(left) - len(right)
        if space < 1:
            self.line(left)
            self.line(right)
        else:
            self.line(left + (fill * space) + right)
        return self

    def three_columns(self, col1: str, col2: str, col3: str):
        col1_w, col3_w = 5, 10
        col2_w = self.columns - col1_w - col3_w
        col1p = col1.ljust(col1_w)
        col2p = (col2[:col2_w]) if len(col2) > col2_w else col2.ljust(col2_w)
        col3p = col3.rjust(col3_w)
        return self.line(col1p + col2p + col3p)

    def get_bytes(self) -> bytes:
        return bytes(self.buffer)


@dataclass
class EmpresaConfig:
    nome: str = "SORVETES GELATTO MANNIA"
    endereco: str = "Rua Guarani, 191 - Corumbataí do Sul - PR"
    telefone: str = "(44) 9.9826-4006"
    colunas: int = 41


def formatar_valor(v: float) -> str:
    # R$ 1.234,56 (separador de milhar '.', decimal ',')
    s = f"{v:,.2f}"
    s = s.replace(",", "X").replace(".", ",").replace("X", ".")
    return f"R$ {s}"

def formatar_quantidade(q: float) -> str:
    # Arredonda para 3 casas e formata com separador de milhar
    s = f"{round(q, 3):,.3f}"
    # Troca os separadores para o padrão brasileiro
    s = s.replace(",", "X").replace(".", ",").replace("X", ".")
    # Remove os zeros à direita e a vírgula caso o número seja inteiro
    return s.rstrip("0").rstrip(",")



def montar_comanda(pedido: dict, empresa: EmpresaConfig) -> bytes:
    """
    Monta a comanda de PRODUÇÃO (sem valores, pro pessoal da cozinha/montagem)
    """
    p = ComandaPrinterBuffer(columns=empresa.colunas)
    p.initialize()

    # Cabeçalho
    p.align_center()
    p.bold(True)
    p.line(empresa.nome)
    p.bold(False)
    p.normal()
    if empresa.endereco:
        p.line(empresa.endereco)
    if empresa.telefone:
        p.line(f"Fone: {empresa.telefone}")
    p.double_separator()

    p.bold(True)
    numero = pedido.get("numero") or "---"
    comanda = pedido.get("id") or "---"
    origem = pedido.get("origem_pedido") or "cardapio_digital"
    p.line(f"PEDIDO {numero}")
    p.line(f"COMANDA {comanda}")
    p.line(f"Origem: {origem}")
    p.bold(False)
    p.normal()

    data_hora = pedido.get("data") or datetime.now().strftime("%d/%m/%Y %H:%M:%S")
    p.line(f"Data/Hora: {data_hora}")

    # Cliente
    p.separator()
    cliente = pedido.get("cliente")
    if cliente:
        p.align_center()
        p.bold(True)
        p.line(f"Cliente: {cliente}")
        p.bold(False)
        p.normal()
        p.align_left()
    if pedido.get("telefone"):
        p.line(f"Fone: {pedido['telefone']}")
    p.align_left()

    # Tipo de pedido / endereço
    tipo = (pedido.get("tipo_pedido") or "entrega").lower()
    p.feed(1)
    p.align_center()
    if tipo in ("local", "mesa"):
        p.bold(True)
        p.line("*** CONSUMO LOCAL ***")
        p.bold(False)
    elif tipo in ("drive_thru", "retirada", "balcao"):
        p.bold(True)
        p.line("*** RETIRADA ***")
        p.bold(False)
    else:
        p.line(f"Tipo Pedido: {tipo.upper()}")
        p.line(f"Endereço: {pedido.get('endereco') or '---'}")
    p.align_left()

    p.separator()

    # Itens
    itens = pedido.get("itens") or []
    largura_qtd = 6
    # Calcula quantos caracteres sobram para a descrição
    largura_desc = max(10, empresa.colunas - largura_qtd)

    p.normal_larg()  # <-- Corrigido: faltavam os parênteses () no seu código
    p.bold(True)
    p.line(f"{'QTDE':<{largura_qtd}}DESCRICAO")
    p.normal()
    p.separator()

    total_itens = len(itens)
    for i, item in enumerate(itens):
        qtd = item.get("qtd", 1)
        descricao = str(item.get("descricao", "Item")).upper()
        qtd_str = str(formatar_quantidade(qtd))

        p.normal_larg()
        p.bold(True)

        # Quebra a descrição em várias linhas respeitando o espaço da coluna
        linhas_desc = textwrap.wrap(descricao, width=largura_desc) or [""]
        
        # A primeira linha leva a quantidade na esquerda
        p.line(f"{qtd_str:<{largura_qtd}}{linhas_desc[0]}")
        
        # As linhas seguintes ficam em branco na coluna da quantidade
        for linha_extra in linhas_desc[1:]:
            p.line(f"{'':<{largura_qtd}}{linha_extra}")

        p.bold(False)
        p.normal()

        # Adicionais com quebra de linha alinhada
        for ad in item.get("adicionais") or []:
            desc_ad = str(ad.get("descricao", "")).upper()
            if not desc_ad:
                continue
            linhas_ad = textwrap.wrap(f"- {desc_ad}", width=largura_desc)
            for idx_ad, l_ad in enumerate(linhas_ad):
                # Se quebrar, indenta 2 espaços a mais para ficar embaixo do texto, não do traço
                prefixo = "" if idx_ad == 0 else "  "
                p.line(f"{'':<{largura_qtd}}{prefixo}{l_ad}")

        # Observação com quebra de linha alinhada
        obs = item.get("observacao")
        if obs:
            p.tight_spacing()
            linhas_obs = textwrap.wrap(f"OBS: {obs}", width=largura_desc)
            for l_obs in linhas_obs:
                p.line(f"{'':<{largura_qtd}}{l_obs}")
            p.default_spacing()

        if i < total_itens - 1:
            p.feed(1)

    p.separator()

    # Pagamento
    pagamento = pedido.get("pagamento")
    if pagamento:
        p.feed(1)
        p.bold(True)
        p.two_columns("PAGAMENTO:", str(pagamento).upper())
        p.bold(False)
        troco_para = pedido.get("troco_para")
        if str(pagamento).lower() == "dinheiro" and troco_para:
            p.line(f"Troco para: {formatar_valor(float(troco_para))}")

    # Rodapé
    p.feed(1)
    p.align_center()
    p.line("Obrigado pela preferencia!")
    p.line(empresa.nome)
    p.feed(2)
    p.align_left()
    p.cut(partial=True)

    return p.get_bytes()


_LABELS_FORMA_PAGAMENTO = {
    "dinheiro": "Dinheiro",
    "pix": "PIX",
    "cartao_debito": "Cartão Débito",
    "cartao_credito": "Cartão Crédito",
    "prazo": "A Prazo",
}


def montar_fechamento(fechamento: dict, empresa: EmpresaConfig) -> bytes:
    """
    Monta a comanda de FECHAMENTO DE CAIXA: vendas por forma de pagamento,
    à vista x a prazo, entradas/saídas manuais com descrição, e a
    reconciliação do dinheiro físico esperado na gaveta.

    `fechamento` é o dicionário retornado por
    backend/models/Caixa.php::obterFechamentoResumo() (ver
    ImpressaoController::pendentesFechamento()).
    """
    p = ComandaPrinterBuffer(columns=empresa.colunas)
    p.initialize()

    # Cabeçalho
    p.align_center()
    p.bold(True)
    p.line(empresa.nome)
    p.bold(False)
    p.normal()
    if empresa.endereco:
        p.line(empresa.endereco)
    if empresa.telefone:
        p.line(f"Fone: {empresa.telefone}")
    p.double_separator()

    p.bold(True)
    p.line("FECHAMENTO DE CAIXA")
    p.line(f"Caixa #{fechamento.get('caixa_id', '---')}")
    p.bold(False)
    p.normal()

    abertura = fechamento.get("data_abertura") or "---"
    fechamento_em = fechamento.get("data_fechamento") or datetime.now().strftime("%Y-%m-%d %H:%M:%S")
    p.line(f"Abertura:    {abertura}")
    p.line(f"Fechamento:  {fechamento_em}")
    p.align_left()

    # Vendas por forma de pagamento
    p.separator()
    p.bold(True)
    p.line("VENDAS POR FORMA DE PAGAMENTO")
    p.bold(False)
    for item in fechamento.get("por_forma_pagamento", []):
        forma = item.get("forma_pagamento", "")
        label = _LABELS_FORMA_PAGAMENTO.get(forma, forma.upper() if forma else "---")
        qtd = item.get("quantidade", 0)
        valor = float(item.get("valor_total", 0) or 0)
        p.two_columns(f"{label} ({qtd}):", formatar_valor(valor))

    p.separator()
    p.two_columns("TOTAL A VISTA:", formatar_valor(float(fechamento.get("total_avista", 0) or 0)))
    p.two_columns("TOTAL A PRAZO:", formatar_valor(float(fechamento.get("total_aprazo", 0) or 0)))
    p.bold(True)
    total_vendas = float(fechamento.get("total_avista", 0) or 0) + float(fechamento.get("total_aprazo", 0) or 0)
    p.two_columns("TOTAL VENDIDO:", formatar_valor(total_vendas))
    p.bold(False)

    # Entradas manuais
    entradas = fechamento.get("entradas_manuais") or []
    if entradas:
        p.feed(1)
        p.separator()
        p.bold(True)
        p.line("ENTRADAS MANUAIS")
        p.bold(False)
        for mov in entradas:
            desc = str(mov.get("descricao") or mov.get("categoria") or "Entrada")
            p.two_columns(desc[: empresa.colunas - 11], formatar_valor(float(mov.get("valor", 0) or 0)))
        p.two_columns("TOTAL ENTRADAS:", formatar_valor(float(fechamento.get("total_entradas_manuais", 0) or 0)))

    # Saídas manuais
    saidas = fechamento.get("saidas_manuais") or []
    if saidas:
        p.feed(1)
        p.separator()
        p.bold(True)
        p.line("SAIDAS MANUAIS")
        p.bold(False)
        for mov in saidas:
            desc = str(mov.get("descricao") or mov.get("categoria") or "Saída")
            p.two_columns(desc[: empresa.colunas - 11], "-" + formatar_valor(float(mov.get("valor", 0) or 0)))
        p.two_columns("TOTAL SAIDAS:", "-" + formatar_valor(float(fechamento.get("total_saidas_manuais", 0) or 0)))

    # Contas a receber quitadas nesta sessão de caixa (dinheiro/pix/cartão
    # recebido pela tela de Contas a Receber — NÃO é venda de pedido, por
    # isso fica em seção própria e não entra no "TOTAL VENDIDO" acima, mas
    # quando o recebimento foi em dinheiro ele entra na conferência da
    # gaveta mais abaixo).
    contas_recebidas = fechamento.get("contas_recebidas") or []
    if contas_recebidas:
        p.feed(1)
        p.separator()
        p.bold(True)
        p.line("CONTAS RECEBIDAS")
        p.bold(False)
        for cr in contas_recebidas:
            cliente = str(cr.get("cliente_nome") or "Cliente")
            forma = str(cr.get("forma_pagamento") or "")
            desc = f"{cliente} ({forma})" if forma else cliente
            p.two_columns(desc[: empresa.colunas - 11], formatar_valor(float(cr.get("valor", 0) or 0)))
        p.two_columns(
            "TOTAL CONTAS RECEBIDAS:",
            formatar_valor(float(fechamento.get("total_contas_recebidas", 0) or 0)),
        )

    # Reconciliação do dinheiro em espécie
    p.feed(1)
    p.double_separator()
    p.bold(True)
    p.line("CONFERENCIA EM DINHEIRO")
    p.bold(False)
    p.two_columns("Saldo inicial:", formatar_valor(float(fechamento.get("saldo_inicial", 0) or 0)))
    vendas_dinheiro = next(
        (i for i in fechamento.get("por_forma_pagamento", []) if i.get("forma_pagamento") == "dinheiro"),
        {"valor_total": 0},
    )
    p.two_columns("(+) Vendas em dinheiro:", formatar_valor(float(vendas_dinheiro.get("valor_total", 0) or 0)))
    contas_recebidas_dinheiro = float(fechamento.get("total_contas_recebidas_dinheiro", 0) or 0)
    if contas_recebidas_dinheiro:
        p.two_columns("(+) Contas recebidas em dinheiro:", formatar_valor(contas_recebidas_dinheiro))
    p.two_columns("(+) Entradas manuais:", formatar_valor(float(fechamento.get("total_entradas_manuais", 0) or 0)))
    p.two_columns("(-) Saidas:", formatar_valor(float(fechamento.get("total_saidas_manuais", 0) or 0)))
    p.double_separator()
    p.bold_double_height()
    p.two_columns("SALDO EM DINHEIRO:", formatar_valor(float(fechamento.get("saldo_dinheiro_apurado", 0) or 0)))
    p.bold(False)
    p.normal()
    p.double_separator()

    # Rodapé
    p.feed(1)
    p.align_center()
    p.line("Conferir o dinheiro na gaveta com o valor acima.")
    p.feed(2)
    p.align_left()
    p.cut(partial=True)

    return p.get_bytes()


def montar_prazo(prazo: dict, empresa: EmpresaConfig) -> bytes:
    """
    Monta a comanda de VENDA A PRAZO: dados do cliente, itens da compra,
    total, e a separação entre o que já foi pago agora e o que ficou a
    prazo (fiado) — com espaço pro cliente assinar confirmando a dívida.

    `prazo` é o dicionário retornado por
    backend/models/Pedido.php::obterResumoPrazo() (ver
    ImpressaoController::pendentesPrazo()).
    """
    p = ComandaPrinterBuffer(columns=empresa.colunas)
    p.initialize()

    # Cabeçalho
    p.align_center()
    p.bold(True)
    p.line(empresa.nome)
    p.bold(False)
    p.normal()
    if empresa.endereco:
        p.line(empresa.endereco)
    if empresa.telefone:
        p.line(f"Fone: {empresa.telefone}")
    p.double_separator()

    p.bold(True)
    p.line("VENDA A PRAZO")
    numero = prazo.get("numero_pedido") or prazo.get("pedido_id") or "---"
    p.line(f"Pedido #{numero}")
    p.bold(False)
    p.normal()

    data_hora = prazo.get("data_hora") or datetime.now().strftime("%d/%m/%Y %H:%M:%S")
    p.line(f"Data/Hora: {data_hora}")
    p.align_left()

    # Cliente
    p.separator()
    p.bold(True)
    p.line(f"Cliente: {prazo.get('cliente_nome') or '---'}")
    p.bold(False)
    if prazo.get("cliente_cpf_cnpj"):
        p.line(f"CPF/CNPJ: {prazo['cliente_cpf_cnpj']}")
    if prazo.get("cliente_telefone"):
        p.line(f"Fone: {prazo['cliente_telefone']}")
    if prazo.get("cliente_endereco"):
        linhas_end = textwrap.wrap(f"Endereco: {prazo['cliente_endereco']}", width=empresa.colunas)
        for l in linhas_end:
            p.line(l)

    # Itens
    p.separator()
    largura_qtd = 6
    largura_desc = max(10, empresa.colunas - largura_qtd)

    p.bold(True)
    p.line(f"{'QTDE':<{largura_qtd}}DESCRICAO")
    p.bold(False)
    p.separator()

    itens = prazo.get("itens") or []
    for item in itens:
        qtd = item.get("qtd", 1)
        descricao = str(item.get("descricao", "Item")).upper()
        qtd_str = formatar_quantidade(qtd)

        linhas_desc = textwrap.wrap(descricao, width=largura_desc) or [""]
        p.line(f"{qtd_str:<{largura_qtd}}{linhas_desc[0]}")
        for linha_extra in linhas_desc[1:]:
            p.line(f"{'':<{largura_qtd}}{linha_extra}")

        p.two_columns(
            f"  {formatar_quantidade(qtd)} x {formatar_valor(float(item.get('valor_unit', 0) or 0))}",
            formatar_valor(float(item.get("subtotal", 0) or 0)),
        )

    # Totais
    p.separator()
    p.bold(True)
    p.two_columns("TOTAL DA COMPRA:", formatar_valor(float(prazo.get("total", 0) or 0)))
    p.bold(False)

    valor_pago = float(prazo.get("valor_pago", 0) or 0)
    valor_prazo = float(prazo.get("valor_prazo", 0) or 0)

    if valor_pago > 0:
        p.two_columns("(-) Pago no ato:", formatar_valor(valor_pago))

    p.bold_double_height()
    p.two_columns("VALOR A PRAZO:", formatar_valor(valor_prazo))
    p.bold(False)
    p.normal()

    if prazo.get("data_vencimento"):
        try:
            venc = datetime.strptime(str(prazo["data_vencimento"])[:10], "%Y-%m-%d").strftime("%d/%m/%Y")
        except ValueError:
            venc = str(prazo["data_vencimento"])
        p.line(f"Vencimento: {venc}")

    # Assinatura
    p.double_separator()
    p.feed(3)
    p.align_center()
    p.line("_________________________________")
    p.line("Assinatura do Cliente")
    p.feed(1)
    p.line("Confirmo a compra acima e o valor")
    p.line("registrado como a prazo (fiado).")
    p.feed(2)
    p.align_left()
    p.cut(partial=True)

    return p.get_bytes()