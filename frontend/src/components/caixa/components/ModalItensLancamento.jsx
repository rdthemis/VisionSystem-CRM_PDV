// ModalItensLancamento.jsx - Mostra os itens do pedido por trás de um
// lançamento do caixa (venda), aberto ao clicar no lançamento na lista.
import React, { useEffect, useState } from 'react';
import pedidosService from '../../../services/pedidosService';
import Logger from '../../../utils/Logger';
import './ModalItensLancamento.css';

const formatarValor = (valor) => `R$ ${Number(valor || 0).toFixed(2).replace('.', ',')}`;

const subtotalItem = (item) => (item.quantidade || 1) * Number(item.preco_unitario || 0);
const subtotalAdicional = (add, item) => (item.quantidade || 1) * Number(add.preco || 0);

const ModalItensLancamento = ({ pedidoId, numeroPedido, onClose }) => {
    const [pedido, setPedido] = useState(null);
    const [loading, setLoading] = useState(true);
    const [erro, setErro] = useState(null);

    useEffect(() => {
        let ativo = true;

        (async () => {
            setLoading(true);
            setErro(null);
            try {
                const resultado = await pedidosService.buscarPorId(pedidoId);
                if (!ativo) return;

                if (resultado && resultado.id) {
                    setPedido(resultado);
                } else {
                    setErro(resultado?.message || 'Pedido não encontrado');
                }
            } catch (error) {
                Logger.error('Erro ao buscar itens do lançamento:', { erro: error });
                if (ativo) setErro('Erro ao carregar os itens deste lançamento');
            } finally {
                if (ativo) setLoading(false);
            }
        })();

        return () => { ativo = false; };
    }, [pedidoId]);

    useEffect(() => {
        const fecharComEsc = (e) => { if (e.key === 'Escape') onClose(); };
        window.addEventListener('keydown', fecharComEsc);
        return () => window.removeEventListener('keydown', fecharComEsc);
    }, [onClose]);

    const itens = pedido?.itens || [];
    const total = itens.reduce(
        (soma, item) => soma
            + subtotalItem(item)
            + (item.adicionais || []).reduce((s, add) => s + subtotalAdicional(add, item), 0),
        0
    );

    return (
        <div className="itens-lancamento-overlay" onClick={onClose}>
            <div
                className="itens-lancamento-modal"
                onClick={(e) => e.stopPropagation()}
                role="dialog"
                aria-modal="true"
            >
                <div className="itens-lancamento-header">
                    <h3>
                        <i className="fas fa-receipt" aria-hidden="true"></i>
                        {' '}
                        {pedido?.numero_pedido
                            ? `Pedido #${pedido.numero_pedido}`
                            : (numeroPedido ? `Pedido #${numeroPedido}` : 'Itens do lançamento')}
                    </h3>
                    <button
                        className="itens-lancamento-fechar"
                        onClick={onClose}
                        aria-label="Fechar"
                        title="Fechar"
                    >
                        ✕
                    </button>
                </div>

                <div className="itens-lancamento-corpo">
                    {loading && (
                        <div className="itens-lancamento-status">
                            <i className="fas fa-spinner fa-spin"></i> Carregando itens...
                        </div>
                    )}

                    {!loading && erro && (
                        <div className="itens-lancamento-status itens-lancamento-erro">
                            <i className="fas fa-exclamation-triangle"></i> {erro}
                        </div>
                    )}

                    {!loading && !erro && pedido && (
                        <>
                            {pedido.cliente_nome && (
                                <p className="itens-lancamento-cliente">
                                    <strong>Cliente:</strong> {pedido.cliente_nome}
                                </p>
                            )}

                            <div className="itens-lancamento-lista">
                                {itens.length === 0 && (
                                    <p>Nenhum item encontrado para este pedido.</p>
                                )}

                                {itens.map((item) => (
                                    <div key={item.id} className="itens-lancamento-item">
                                        <div className="itens-lancamento-item-linha">
                                            <span>{item.quantidade}x {item.produto_nome}</span>
                                            <span>{formatarValor(subtotalItem(item))}</span>
                                        </div>

                                        {(item.adicionais || []).map((add, idx) => (
                                            <div key={idx} className="itens-lancamento-adicional">
                                                <span>+ {add.nome}</span>
                                                {add.preco > 0 && (
                                                    <span>{formatarValor(subtotalAdicional(add, item))}</span>
                                                )}
                                            </div>
                                        ))}

                                        {item.observacoes && (
                                            <div className="itens-lancamento-obs">
                                                OBS: {item.observacoes}
                                            </div>
                                        )}
                                    </div>
                                ))}
                            </div>

                            <div className="itens-lancamento-total">
                                <span>TOTAL:</span>
                                <span>{formatarValor(total)}</span>
                            </div>

                            {pedido.forma_pagamento && (
                                <p className="itens-lancamento-pagamento">
                                    <strong>Pagamento:</strong> {pedido.forma_pagamento}
                                </p>
                            )}
                        </>
                    )}
                </div>
            </div>
        </div>
    );
};

export default ModalItensLancamento;
