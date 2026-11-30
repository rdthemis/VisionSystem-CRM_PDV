-- ============================================
-- MIGRATION: Fila de impressão da comanda de venda a prazo
-- ============================================
-- Quando um pagamento é registrado com forma_pagamento = 'prazo' (ver
-- Pedido::registrarPagamento() em backend/models/Pedido.php), o cliente
-- passa a dever esse valor (vira uma conta a receber) e precisa assinar
-- uma comanda confirmando a compra e o valor pendente — é isso que essa
-- fila imprime, pelo mesmo esquema de polling que já existe para as
-- comandas de pedido e de fechamento de caixa (ver
-- backend/controllers/ImpressaoController.php e print-agent/agent.py).

CREATE TABLE IF NOT EXISTS `prazo_impressao` (
  `id` int NOT NULL AUTO_INCREMENT,
  `pedido_id` int NOT NULL,
  `conta_receber_id` int DEFAULT NULL,
  `dados` JSON NOT NULL COMMENT 'Resumo da venda a prazo (cliente, itens, valor pago, valor a prazo, vencimento)',
  `status` enum('pendente','processando','impressa','erro') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'pendente',
  `tentativas` int NOT NULL DEFAULT 0,
  `erro_mensagem` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `criado_em` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `atualizado_em` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `impresso_em` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_status` (`status`, `id`),
  KEY `idx_pedido_id` (`pedido_id`),
  CONSTRAINT `prazo_impressao_ibfk_1` FOREIGN KEY (`pedido_id`) REFERENCES `pedidos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Fila de impressão das comandas de venda a prazo (assinatura do cliente)';
