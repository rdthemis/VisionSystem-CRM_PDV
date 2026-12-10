<?php

// models/Caixa.php

class Caixa
{
    private $conn;
    private $table_caixa = 'caixa';
    private $table_movimentos = 'caixa_movimentos';

    // Propriedades
    public $id;
    public $data_abertura;
    public $data_fechamento;
    public $saldo_inicial;
    public $saldo_final;
    public $status;
    public $usuario_abertura;
    public $usuario_fechamento;
    public $observacoes_abertura;
    public $observacoes_fechamento;

    public function __construct($db)
    {
        $this->conn = $db;
    }

    // Verificar se há caixa aberto
    public function verificarCaixaAberto()
    {
        try {
            Logger::debug('Verificando caixa aberto', [
                'tabela' => $this->table_caixa,
            ]);

            $query = "SELECT * FROM {$this->table_caixa} WHERE status = 'aberto' ORDER BY data_abertura DESC LIMIT 1";

            $stmt = $this->conn->prepare($query);
            $stmt->execute();
            $resultado = $stmt->fetch(PDO::FETCH_ASSOC);

            Logger::debug('Resultado da verificação', ['resultado' => $resultado]);

            return $resultado ?: false;
        } catch (Exception $e) {
            Logger::error('Falha ao verificar caixa', [
                'erro' => $e->getMessage(),
            ]);

            // Mensagem genérica para o usuário (não vaza detalhes técnicos)
            return ['success' => false, 'message' => 'Não foi possível abrir o caixa'];
        }
    }

    // Abrir caixa
    public function abrirCaixa($saldoInicial, $usuarioId, $observacoes = '')
    {
        try {
            Logger::debug('Abrir caixa', [
                'Saldo Inicial: ' => $saldoInicial,
                'Usuario ID: ' => $usuarioId,
                'Observações: ' => $observacoes,
                'Tabela nome: ' => $this->table_caixa,
            ]);

            // Verificar se já existe caixa aberto
            $caixaAberto = $this->verificarCaixaAberto();
            Logger::info('Verificação caixa aberto: ', [
                'Caixa: ' => $caixaAberto,
            ]);

            if ($caixaAberto) {
                Logger::warn('Verificação caixa aberto: ', [
                    'Caixa: ' => $caixaAberto,
                ]);

                return ['success' => false, 'message' => 'Já existe um caixa aberto'];
            }

            // Preparar query
            $query = "INSERT INTO {$this->table_caixa} 
                  (saldo_inicial, usuario_abertura, observacoes_abertura, status) 
                  VALUES (?, ?, ?, 'aberto')";

            $stmt = $this->conn->prepare($query);

            if (!$stmt) {
                Logger::error('Erro ao registrar abertura do caixa: ', [
                    'Erro: ' => $this->conn->errorInfo(),
                ]);

                return ['success' => false, 'message' => 'Erro ao registrar abertura do caixa'];
            }

            $resultado = $stmt->execute([
                $saldoInicial,
                $usuarioId,
                $observacoes,
            ]);

            if (!$resultado) {
                $errorInfo = $stmt->errorInfo();
                Logger::error('Erro SQL: ', [
                    'Erro: ' => $errorInfo,
                ]);

                return ['success' => false, 'message' => 'Erro SQL: '.$errorInfo[2]];
            }

            $caixaId = $this->conn->lastInsertId();
            Logger::debug('Caixa aberto com sucesso: ', [
                'Caixa ID: ' => $caixaId,
            ]);

            if ($caixaId) {
                Logger::info('Caixa aberto com sucesso: ', [
                    'Caixa ID ' => $caixaId,
                    'Saldo inicial: R$' => $saldoInicial,
                ]);

                return [
                    'success' => true,
                    'message' => 'Caixa aberto com sucesso',
                    'data' => [
                        'id' => $caixaId,
                        'saldo_inicial' => $saldoInicial,
                        'status' => 'aberto',
                    ],
                ];
            } else {
                Logger::warn('lastInsertId retornou 0');

                return ['success' => false, 'message' => 'Erro: não foi possível obter ID do caixa criado'];
            }
        } catch (Exception $e) {
            Logger::error('Exception', [
                'Exception ao abrir caixa: ' => $e->getMessage(),
                'Stack trace: ' => $e->getTraceAsString(),
            ]);

            return ['success' => false, 'message' => 'Erro interno:'];
        }
    }

    // Adicionar movimento ao caixa
    public function adicionarMovimento($tipo, $valor, $descricao, $categoria, $usuario_id, $pedido_id = null)
    {
        try {
            $caixaAberto = $this->verificarCaixaAberto();
            if (!$caixaAberto) {
                return ['success' => false, 'message' => 'Nenhum caixa aberto'];
            }

            // Validar saldo para saídas
            if ($tipo === 'saida') {
                $saldoAtual = $this->calcularSaldoAtual($caixaAberto['id']);
                if ($valor > $saldoAtual) {
                    return ['success' => false, 'message' => 'Saldo insuficiente no caixa'];
                }
            }

            $query = "INSERT INTO {$this->table_movimentos} 
                      (caixa_id, tipo, valor, descricao, categoria, usuario_id, pedido_id) 
                      VALUES (?, ?, ?, ?, ?, ?, ?)";

            $stmt = $this->conn->prepare($query);
            $resultado = $stmt->execute([
                $caixaAberto['id'],
                $tipo,
                $valor,
                $descricao,
                $categoria,
                $usuario_id,
                $pedido_id,
            ]);

            if ($resultado) {
                $movimento_id = $this->conn->lastInsertId();
                Logger::info('Movimento no caixa', [
                    'tipo' => $tipo,
                    'valor' => $valor,
                    'descricao' => $descricao,
                ]);

                return [
                    'success' => true,
                    'message' => 'Movimento registrado com sucesso',
                    'data' => ['id' => $movimento_id],
                ];
            }

            return ['success' => false, 'message' => 'Erro ao registrar movimento'];
        } catch (Exception $e) {
            Logger::error('Erro ao adicionar movimento', [
                'Erro: ' => $e->getMessage(),
            ]);

            return ['success' => false, 'message' => 'Erro ao registrar movimento: '];
        }
    }

    // Buscar movimentos do caixa
    public function buscarMovimentos($caixa_id = null, $filtros = [])
    {
        try {
            $where = [];
            $params = [];

            if ($caixa_id) {
                $where[] = 'cm.caixa_id = ?';
                $params[] = $caixa_id;
            } else {
                // Se não especificar, buscar do caixa atual
                $caixaAberto = $this->verificarCaixaAberto();
                if ($caixaAberto) {
                    $where[] = 'cm.caixa_id = ?';
                    $params[] = $caixaAberto['id'];
                }
            }

            if (!empty($filtros['tipo'])) {
                $where[] = 'cm.tipo = ?';
                $params[] = $filtros['tipo'];
            }

            if (!empty($filtros['categoria'])) {
                $where[] = 'cm.categoria = ?';
                $params[] = $filtros['categoria'];
            }

            if (!empty($filtros['data_inicio'])) {
                $where[] = 'DATE(cm.created_at) >= ?';
                $params[] = $filtros['data_inicio'];
            }

            if (!empty($filtros['data_fim'])) {
                $where[] = 'DATE(cm.created_at) <= ?';
                $params[] = $filtros['data_fim'];
            }

            $whereClause = !empty($where) ? 'WHERE '.implode(' AND ', $where) : '';

            $query = "SELECT 
                        cm.*,
                        u.nome as usuario_nome,
                        p.numero_pedido
                      FROM {$this->table_movimentos} cm
                      LEFT JOIN usuarios u ON cm.usuario_id = u.id
                      LEFT JOIN pedidos p ON cm.pedido_id = p.id
                      {$whereClause}
                      ORDER BY cm.created_at DESC";

            $stmt = $this->conn->prepare($query);
            $stmt->execute($params);

            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            Logger::error('Erro ao buscar movimentos', [
                'Erro: ' => $e->getMessage(),
            ]);

            return [];
        }
    }

    // Adicione este método na sua classe Caixa (models/Caixa.php)

    public function fecharCaixa($usuarioId, $observacoes = '')
    {
        try {
            // Verificar se existe caixa aberto
            $caixaAberto = $this->verificarCaixaAberto();
            if (!$caixaAberto) {
                return ['success' => false, 'message' => 'Nenhum caixa aberto para fechar'];
            }

            // Calcular saldo final
            $saldoFinal = $this->calcularSaldoAtual($caixaAberto['id']);

            $query = "UPDATE {$this->table_caixa} 
                  SET status = 'fechado', 
                      data_fechamento = NOW(), 
                      saldo_final = ?, 
                      usuario_fechamento = ?, 
                      observacoes_fechamento = ? 
                  WHERE id = ?";

            $stmt = $this->conn->prepare($query);
            $resultado = $stmt->execute([
                $saldoFinal,
                $usuarioId,
                $observacoes,
                $caixaAberto['id'],
            ]);

            if ($resultado) {
                Logger::info('Caixa fechado', [
                    'Caixa ID' => $caixaAberto['id'],
                    'Saldo final: R$' => $saldoFinal,
                ]);

                // Monta o resumo detalhado (vendas por forma de pagamento, à
                // vista/a prazo, movimentos manuais e reconciliação de
                // dinheiro) e enfileira a comanda de fechamento para o
                // agente de impressão da loja buscar — tudo automático,
                // sem precisar de uma segunda chamada do frontend.
                $resumo = $this->obterFechamentoResumo($caixaAberto['id']);
                if ($resumo['success']) {
                    $this->enfileirarImpressaoFechamento($caixaAberto['id'], $resumo['data']);
                } else {
                    Logger::error('Falha ao montar resumo de fechamento para impressão', [
                        'Caixa ID' => $caixaAberto['id'],
                        'Erro' => $resumo['message'] ?? null,
                    ]);
                }

                return [
                    'success' => true,
                    'message' => 'Caixa fechado com sucesso',
                    'data' => [
                        'id' => $caixaAberto['id'],
                        'saldo_inicial' => $caixaAberto['saldo_inicial'],
                        'saldo_final' => $saldoFinal,
                        'data_fechamento' => date('Y-m-d H:i:s'),
                        'fechamento' => $resumo['data'] ?? null,
                    ],
                ];
            }

            return ['success' => false, 'message' => 'Erro ao fechar caixa'];
        } catch (Exception $e) {
            Logger::error('Erro ao fechar caixa: ', [
                'Erro: ' => $e->getMessage(),
            ]);

            return ['success' => false, 'message' => 'Erro ao fechar caixa: '];
        }
    }

    // Método auxiliar para calcular saldo atual (se ainda não existir)
    private function calcularSaldoAtual($caixaId)
    {
        try {
            $query = "SELECT 
                    c.saldo_inicial,
                    COALESCE(SUM(CASE WHEN cm.tipo = 'entrada' THEN cm.valor ELSE 0 END), 0) as total_entradas,
                    COALESCE(SUM(CASE WHEN cm.tipo = 'saida' THEN cm.valor ELSE 0 END), 0) as total_saidas
                  FROM {$this->table_caixa} c
                  LEFT JOIN {$this->table_movimentos} cm ON c.id = cm.caixa_id
                  WHERE c.id = ?
                  GROUP BY c.id, c.saldo_inicial";

            $stmt = $this->conn->prepare($query);
            $stmt->execute([$caixaId]);
            $resultado = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($resultado) {
                return $resultado['saldo_inicial'] + $resultado['total_entradas'] - $resultado['total_saidas'];
            }

            return 0;
        } catch (Exception $e) {
            Logger::error('Erro Calcular saldo', [
                'Erro: ' => $e->getMessage(),
            ]);

            return 0;
        }
    }

    // Obter resumo do caixa
    public function obterResumo($caixa_id = null)
    {
        try {
            if (!$caixa_id) {
                $caixaAberto = $this->verificarCaixaAberto();
                if (!$caixaAberto) {
                    return [
                        'caixa_aberto' => false,
                        'saldo_inicial' => 0,
                        'total_entradas' => 0,
                        'total_saidas' => 0,
                        'saldo_atual' => 0,
                        'total_movimentos' => 0,
                    ];
                }
                $caixa_id = $caixaAberto['id'];
                $caixaDados = $caixaAberto;
            } else {
                $query = "SELECT * FROM {$this->table_caixa} WHERE id = ?";
                $stmt = $this->conn->prepare($query);
                $stmt->execute([$caixa_id]);
                $caixaDados = $stmt->fetch(PDO::FETCH_ASSOC);
            }

            $query = "SELECT 
                        COUNT(*) as total_movimentos,
                        COALESCE(SUM(CASE WHEN tipo = 'entrada' THEN valor ELSE 0 END), 0) as total_entradas,
                        COALESCE(SUM(CASE WHEN tipo = 'saida' THEN valor ELSE 0 END), 0) as total_saidas
                      FROM {$this->table_movimentos}
                      WHERE caixa_id = ?";

            $stmt = $this->conn->prepare($query);
            $stmt->execute([$caixa_id]);
            $resumo = $stmt->fetch(PDO::FETCH_ASSOC);

            $saldo_atual = $caixaDados['saldo_inicial'] + $resumo['total_entradas'] - $resumo['total_saidas'];

            return [
                'caixa_aberto' => $caixaDados['status'] === 'aberto',
                'caixa_id' => $caixa_id,
                'data_abertura' => $caixaDados['data_abertura'],
                'saldo_inicial' => floatval($caixaDados['saldo_inicial']),
                'total_entradas' => floatval($resumo['total_entradas']),
                'total_saidas' => floatval($resumo['total_saidas']),
                'saldo_atual' => $saldo_atual,
                'total_movimentos' => intval($resumo['total_movimentos']),
                'status' => $caixaDados['status'],
            ];
        } catch (Exception $e) {
            Logger::error('Erro no resumo', [
                'Erro: ' => $e->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * Resumo detalhado para a comanda de fechamento de caixa: vendas
     * finalizadas dentro da janela exata de abertura→fechamento desta
     * sessão (não por data de calendário — assim um caixa fica certo
     * mesmo virando a meia-noite ou havendo mais de uma sessão no dia),
     * separadas por forma de pagamento e à vista/a prazo; movimentos
     * manuais (sangria/reforço, sem pedido vinculado) com descrição; e a
     * reconciliação do dinheiro físico esperado na gaveta.
     *
     * Importante: toda venda (dinheiro, cartão, PIX) já gera um
     * caixa_movimentos 'entrada' com pedido_id preenchido (ver
     * adicionarMovimento() e o fluxo de pagamento no frontend) — então
     * aqui tratamos como "manual" só o que NÃO tem pedido_id, pra não
     * misturar venda com reforço/ajuste de caixa.
     */
    public function obterFechamentoResumo($caixaId)
    {
        try {
            $stmt = $this->conn->prepare("SELECT * FROM {$this->table_caixa} WHERE id = ?");
            $stmt->execute([$caixaId]);
            $caixa = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$caixa) {
                return ['success' => false, 'message' => 'Caixa não encontrado'];
            }

            $inicio = $caixa['data_abertura'];
            $fim = $caixa['data_fechamento'] ?? date('Y-m-d H:i:s');

            // Vendas dentro da janela desta sessão, por forma de pagamento.
            // 🔧 FIX: antes isso lia pedidos.forma_pagamento, que só é
            // preenchido na criação do pedido e NUNCA é atualizado pelo fluxo
            // real de pagamento (Pedido::registrarPagamento() só grava a forma
            // em pedido_pagamentos; quem atualiza pedidos.status/valor_pago é o
            // trigger tr_pedido_pagamentos_after_insert, que não mexe em
            // forma_pagamento) — por isso a comanda de fechamento saía sem a
            // forma de pagamento. Além disso, um pedido pago em mais de uma
            // forma (parte dinheiro + parte PIX) tem UMA linha em pedidos mas
            // VÁRIAS em pedido_pagamentos, então somar por pedidos.total
            // também contava errado nesse caso. A fonte correta é
            // pedido_pagamentos, somando pp.valor (não p.total) por forma.
            $sqlVendas = "SELECT
                            pp.forma_pagamento AS forma_pagamento,
                            COUNT(*) AS quantidade,
                            SUM(pp.valor) AS valor_total
                          FROM pedido_pagamentos pp
                          INNER JOIN pedidos p ON p.id = pp.pedido_id
                          WHERE pp.created_at BETWEEN ? AND ?
                            AND p.status <> 'cancelado'
                          GROUP BY pp.forma_pagamento";
            $stmt = $this->conn->prepare($sqlVendas);
            $stmt->execute([$inicio, $fim]);
            $linhas = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $porForma = [];
            foreach ($linhas as $linha) {
                $porForma[$linha['forma_pagamento']] = [
                    'forma_pagamento' => $linha['forma_pagamento'],
                    'quantidade' => (int) $linha['quantidade'],
                    'valor_total' => (float) $linha['valor_total'],
                ];
            }

            $formasCanonicas = ['dinheiro', 'pix', 'cartao_debito', 'cartao_credito', 'prazo'];
            $resumoFormas = [];
            foreach ($formasCanonicas as $forma) {
                $resumoFormas[] = $porForma[$forma] ?? [
                    'forma_pagamento' => $forma,
                    'quantidade' => 0,
                    'valor_total' => 0.0,
                ];
                unset($porForma[$forma]);
            }
            foreach ($porForma as $extra) {
                $resumoFormas[] = $extra;
            }

            $totalVendas = 0;
            $totalAPrazo = 0;
            $totalDinheiro = 0;
            foreach ($resumoFormas as $item) {
                $totalVendas += $item['valor_total'];
                if ($item['forma_pagamento'] === 'prazo') {
                    $totalAPrazo += $item['valor_total'];
                }
                if ($item['forma_pagamento'] === 'dinheiro') {
                    $totalDinheiro += $item['valor_total'];
                }
            }
            $totalAVista = $totalVendas - $totalAPrazo;

            // Movimentos manuais desta sessão (sangria, reforço, ajuste — sem pedido vinculado)
            $sqlManuais = "SELECT cm.id, cm.tipo, cm.valor, cm.descricao, cm.categoria, cm.created_at,
                                  u.nome AS usuario_nome
                           FROM {$this->table_movimentos} cm
                           LEFT JOIN usuarios u ON cm.usuario_id = u.id
                           WHERE cm.caixa_id = ? AND cm.pedido_id IS NULL
                           ORDER BY cm.created_at ASC";
            $stmt = $this->conn->prepare($sqlManuais);
            $stmt->execute([$caixaId]);
            $movimentosManuais = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $entradasManuais = [];
            $saidasManuais = [];
            $totalEntradasManuais = 0;
            $totalSaidasManuais = 0;
            foreach ($movimentosManuais as $mov) {
                $mov['valor'] = (float) $mov['valor'];
                if ($mov['tipo'] === 'entrada') {
                    $entradasManuais[] = $mov;
                    $totalEntradasManuais += $mov['valor'];
                } else {
                    $saidasManuais[] = $mov;
                    $totalSaidasManuais += $mov['valor'];
                }
            }

            // Saídas ligadas a um pedido (raro, ex: estorno) também tiram dinheiro
            // físico da gaveta — soma à parte pra não perder isso da conferência
            $sqlSaidasVinculadas = "SELECT cm.id, cm.valor, cm.descricao, cm.categoria, cm.created_at,
                                           u.nome AS usuario_nome
                                    FROM {$this->table_movimentos} cm
                                    LEFT JOIN usuarios u ON cm.usuario_id = u.id
                                    WHERE cm.caixa_id = ? AND cm.tipo = 'saida' AND cm.pedido_id IS NOT NULL
                                    ORDER BY cm.created_at ASC";
            $stmt = $this->conn->prepare($sqlSaidasVinculadas);
            $stmt->execute([$caixaId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $saida) {
                $saida['valor'] = (float) $saida['valor'];
                $saidasManuais[] = $saida;
                $totalSaidasManuais += $saida['valor'];
            }

            // 🆕 Contas a receber quitadas (total ou parcialmente) dentro desta
            // sessão de caixa. Isso é dinheiro/pix/cartão que entrou fisicamente
            // no caixa/conta da loja através da tela de Contas a Receber
            // (ContasReceber::adicionarPagamento(), tabela `pagamentos`) — não
            // tem pedido por trás, então não aparecia em nenhum lugar do
            // fechamento, e quando o recebimento era em dinheiro, esse valor
            // ficava de fora da conferência do caixa (reclamação do Reinaldo).
            // Fica como seção própria: NÃO soma em total_vendas/total_avista
            // (não é venda), mas entra na conferência de dinheiro quando a
            // forma de pagamento registrada foi "Dinheiro".
            $sqlContasRecebidas = "SELECT pg.valor_pago, pg.forma_pagamento, pg.created_at,
                                          cr.descricao AS conta_descricao, cr.numero_documento,
                                          cl.nome AS cliente_nome
                                   FROM pagamentos pg
                                   INNER JOIN contas_receber cr ON cr.id = pg.conta_receber_id
                                   LEFT JOIN clientes cl ON cl.id = cr.cliente_id
                                   WHERE pg.created_at BETWEEN ? AND ?
                                   ORDER BY pg.created_at ASC";
            $stmt = $this->conn->prepare($sqlContasRecebidas);
            $stmt->execute([$inicio, $fim]);

            $contasRecebidas = [];
            $totalContasRecebidas = 0;
            $totalContasRecebidasDinheiro = 0;
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $pg) {
                $valor = (float) $pg['valor_pago'];
                // forma_pagamento aqui é texto livre ("Dinheiro", "PIX", ...),
                // vindo do <select> de Contas a Receber — não é o mesmo enum
                // de pedido_pagamentos, então comparamos sem diferenciar
                // maiúsculas/minúsculas.
                $ehDinheiro = stripos((string) $pg['forma_pagamento'], 'dinheiro') !== false;

                $contasRecebidas[] = [
                    'cliente_nome'    => $pg['cliente_nome'] ?: 'Cliente não identificado',
                    'descricao'       => $pg['conta_descricao'],
                    'forma_pagamento' => $pg['forma_pagamento'],
                    'valor'           => $valor,
                ];

                $totalContasRecebidas += $valor;
                if ($ehDinheiro) {
                    $totalContasRecebidasDinheiro += $valor;
                }
            }

            $saldoInicial = (float) $caixa['saldo_inicial'];
            $saldoDinheiroApurado = $saldoInicial + $totalDinheiro + $totalContasRecebidasDinheiro
                + $totalEntradasManuais - $totalSaidasManuais;

            return [
                'success' => true,
                'data' => [
                    'caixa_id' => (int) $caixa['id'],
                    'data_abertura' => $caixa['data_abertura'],
                    'data_fechamento' => $caixa['data_fechamento'],
                    'status' => $caixa['status'],
                    'saldo_inicial' => $saldoInicial,
                    'por_forma_pagamento' => $resumoFormas,
                    'total_vendas' => $totalVendas,
                    'total_avista' => $totalAVista,
                    'total_aprazo' => $totalAPrazo,
                    'entradas_manuais' => $entradasManuais,
                    'saidas_manuais' => $saidasManuais,
                    'total_entradas_manuais' => $totalEntradasManuais,
                    'total_saidas_manuais' => $totalSaidasManuais,
                    'contas_recebidas' => $contasRecebidas,
                    'total_contas_recebidas' => $totalContasRecebidas,
                    'total_contas_recebidas_dinheiro' => $totalContasRecebidasDinheiro,
                    'saldo_dinheiro_apurado' => $saldoDinheiroApurado,
                ],
            ];
        } catch (Exception $e) {
            Logger::error('Erro ao montar resumo de fechamento', [
                'Erro: ' => $e->getMessage(),
            ]);

            return ['success' => false, 'message' => 'Erro ao montar resumo de fechamento'];
        }
    }

    /**
     * Enfileira a comanda de fechamento para o agente de impressão da loja
     * buscar (mesmo esquema de polling usado para comandas de pedido, ver
     * ImpressaoController::pendentesFechamento()).
     */
    private function enfileirarImpressaoFechamento($caixaId, array $resumo)
    {
        try {
            $stmt = $this->conn->prepare(
                'INSERT INTO fechamentos_impressao (caixa_id, dados) VALUES (?, ?)'
            );
            $stmt->execute([$caixaId, json_encode($resumo, JSON_UNESCAPED_UNICODE)]);
        } catch (Exception $e) {
            Logger::error('Erro ao enfileirar impressão de fechamento', [
                'Caixa ID' => $caixaId,
                'Erro' => $e->getMessage(),
            ]);
        }
    }
}
