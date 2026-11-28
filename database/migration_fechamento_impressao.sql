-- ============================================
-- MIGRATION: Fila de impressão da comanda de fechamento de caixa
-- ============================================
-- O agente de impressão da loja (print-agent/agent.py) já tinha uma fila
-- para comandas de pedido (coluna status_impressao na tabela pedidos).
-- Uma comanda de fechamento de caixa não tem um pedido por trás, então
-- precisa da própria fila — esta tabela guarda o resumo já calculado
-- (JSON) no momento em que o caixa é fechado (ver
-- backend/models/Caixa.php::fecharCaixa()) e o agente consome em
-- GET /impressao/fechamento/pendentes, exatamente como já faz para
-- pedidos em GET /impressao/pendentes.

CREATE TABLE IF NOT EXISTS `fechamentos_impressao` (
  `id` int NOT NULL AUTO_INCREMENT,
  `caixa_id` int NOT NULL,
  `dados` JSON NOT NULL COMMENT 'Resumo do fechamento (vendas por forma de pagamento, manuais, saldo apurado)',
  `status` enum('pendente','processando','impressa','erro') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'pendente',
  `tentativas` int NOT NULL DEFAULT 0,
  `erro_mensagem` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `criado_em` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `atualizado_em` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `impresso_em` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_status` (`status`, `id`),
  KEY `idx_caixa_id` (`caixa_id`),
  CONSTRAINT `fechamentos_impressao_ibfk_1` FOREIGN KEY (`caixa_id`) REFERENCES `caixa` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Fila de impressão das comandas de fechamento de caixa';
