<?php

// controllers/CategoriaController.php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Categoria.php';

require_once __DIR__ . '/../config/environment.php';
require_once __DIR__ . '/../config/SecurityHeaders.php';

SecurityHeaders::apply(IS_PRODUCTION);
SecurityHeaders::applyForAPI();

class CategoriaController
{
    public $database;
    public $db;
    public $categoria;

    public function __construct()
    {
        $this->database = new Database();
        $this->db = $this->database->getConnection();
        $this->categoria = new Categoria($this->db);
    }

    public function processar()
    {
        $method = $_SERVER['REQUEST_METHOD'];

        switch ($method) {
            case 'GET':
                $this->listar();
                break;
            case 'POST':
                $this->criar();
                break;
            case 'PUT':
                $this->atualizar();
                break;
            case 'DELETE':
                $this->deletar();
                break;
            default:
                sendErrorResponse('Método não permitido', 405);
        }
    }

    public function listar()
    {
        try {
            // Se tem ID na URL, busca específica
            if (isset($_GET['id'])) {
                $categoria = $this->categoria->buscarPorId($_GET['id']);

                if ($categoria) {
                    http_response_code(200);
                    echo json_encode([
                        'success' => true,
                        'data' => $categoria,
                    ]);
                } else {
                    http_response_code(404);
                    echo json_encode([
                        'success' => false,
                        'message' => 'Categoria não encontrada',
                    ]);
                }
            } else {
                // Busca todas as categorias
                $categorias = $this->categoria->buscarTodas();

                http_response_code(200);
                echo json_encode([
                    'success' => true,
                    'data' => $categorias,
                ]);
            }

            return; // ✅ IMPORTANTE: encerrar função
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Erro ao buscar categorias: ' . $e->getMessage(),
            ]);

            return;
        }
    }

    public function criar()
    {
        try {
            // Pegar dados do POST
            $dados = json_decode(file_get_contents('php://input'), true);

            // Validar dados obrigatórios
            if (empty($dados['nome'])) {
                sendErrorResponse('Nome é obrigatório', 400);
            }

            // Definir propriedades
            $this->categoria->nome = $dados['nome'];
            $this->categoria->descricao = $dados['descricao'] ?? '';
            $this->categoria->ativo = $dados['ativo'] ?? true;

            // Criar categoria
            // 🔧 FIX: este método nunca respondia nada (nem em sucesso, nem
            // em falha) — o corpo da resposta HTTP ficava vazio, e o
            // frontend quebrava com "Unexpected end of JSON input" ao tentar
            // ler um JSON que não existe.
            if ($this->categoria->criar()) {
                http_response_code(201);
                echo json_encode([
                    'success' => true,
                    'message' => 'Categoria criada com sucesso',
                    'data' => [
                        'id' => $this->categoria->id,
                        'nome' => $this->categoria->nome,
                        'descricao' => $this->categoria->descricao,
                        'ativo' => (bool) $this->categoria->ativo,
                    ],
                ]);
            } else {
                http_response_code(500);
                echo json_encode([
                    'success' => false,
                    'message' => 'Erro ao criar categoria',
                ]);
            }
        } catch (Exception $e) {
            sendErrorResponse('Erro ao criar categoria: ' . $e->getMessage(), 500);
        }
    }

    public function atualizar()
    {
        try {
            // Pegar dados do PUT
            $dados = json_decode(file_get_contents('php://input'), true);

            // Validar dados obrigatórios
            if (empty($dados['id']) || empty($dados['nome'])) {
                sendErrorResponse('ID e nome são obrigatórios', 400);
            }

            // Definir propriedades
            // 🔧 FIX: "?? 1" só cai no padrão quando a chave não existe ou é
            // null — um "ativo": false enviado pelo frontend chega aqui
            // intacto como false, então isso em si já funcionava. O problema
            // real era a falta de resposta (ver abaixo).
            $this->categoria->id = $dados['id'];
            $this->categoria->nome = $dados['nome'];
            $this->categoria->descricao = $dados['descricao'] ?? '';
            $this->categoria->ativo = $dados['ativo'] ?? 1;

            // Atualizar categoria
            // 🔧 FIX: idem — nunca respondia nada, causando o
            // "Unexpected end of JSON input" sempre que o PUT chegava aqui
            // (não só ao desmarcar "ativo", em qualquer edição).
            if ($this->categoria->atualizar()) {
                http_response_code(200);
                echo json_encode([
                    'success' => true,
                    'message' => 'Categoria atualizada com sucesso',
                    'data' => [
                        'id' => $this->categoria->id,
                        'nome' => $this->categoria->nome,
                        'descricao' => $this->categoria->descricao,
                        'ativo' => (bool) $this->categoria->ativo,
                    ],
                ]);
            } else {
                http_response_code(500);
                echo json_encode([
                    'success' => false,
                    'message' => 'Erro ao atualizar categoria',
                ]);
            }
        } catch (Exception $e) {
            sendErrorResponse('Erro ao atualizar categoria: ' . $e->getMessage(), 500);
        }
    }

    public function deletar()
    {
        try {
            // Pegar dados do DELETE
            $dados = json_decode(file_get_contents('php://input'), true);

            // Validar ID
            if (empty($dados['id'])) {
                sendErrorResponse('ID é obrigatório', 400);
            }

            $this->categoria->id = $dados['id'];

            // Deletar categoria
            // 🔧 FIX: idem — nunca respondia nada.
            if ($this->categoria->deletar()) {
                http_response_code(200);
                echo json_encode([
                    'success' => true,
                    'message' => 'Categoria excluída com sucesso',
                ]);
            } else {
                http_response_code(500);
                echo json_encode([
                    'success' => false,
                    'message' => 'Erro ao excluir categoria',
                ]);
            }
        } catch (Exception $e) {
            sendErrorResponse('Erro ao excluir categoria: ' . $e->getMessage(), 500);
        }
    }
}
// ❌ REMOVER ESTAS LINHAS - execução automática causa conflito!
// $controller = new CategoriaController();
// $controller->processar();

// ✅ ADICIONAR: Só executar se chamado diretamente
if (basename(__FILE__) == basename($_SERVER['SCRIPT_FILENAME'])) {
    $controller = new CategoriaController();
    $controller->processar();
}
