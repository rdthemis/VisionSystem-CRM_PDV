<?php
// models/Categoria.php

class Categoria
{
    private $conn;
    private $table_name = 'categorias';

    // Propriedades da categoria
    public $id;
    public $nome;
    public $descricao;
    public $ativo;
    public $created_at;
    public $updated_at;

    public function __construct($db)
    {
        $this->conn = $db;
    }

    // Buscar todas as categorias (ativas e inativas)
    // 🔧 FIX: este método é o único usado pela tela de administração de
    // categorias (/categorias GET, sem filtro). Com "WHERE ativo = 1", assim
    // que o usuário desativava uma categoria ela sumia da própria tela de
    // gerenciamento — sem jeito de reabri-la para reativar. Quem precisa de
    // só categorias ativas é o cardápio público (CardapioController::
    // categorias(), que já tem seu próprio filtro) e o catálogo do PDV, que
    // filtra a partir dos produtos retornados por Produto::buscarTodos().
    public function buscarTodas()
    {
        $query = 'SELECT id, nome, descricao, ativo, created_at, updated_at
                  FROM ' . $this->table_name . '
                  ORDER BY nome';

        $stmt = $this->conn->prepare($query);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    // Buscar categoria por ID
    public function buscarPorId($id)
    {
        $query = 'SELECT id, nome, descricao, ativo, created_at, updated_at 
                  FROM ' . $this->table_name . ' 
                  WHERE id = :id';

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':id', $id);
        $stmt->execute();

        return $stmt->fetch();
    }

    // Criar nova categoria
    public function criar()
    {
        $query = 'INSERT INTO ' . $this->table_name . ' 
                  (nome, descricao, ativo) 
                  VALUES (:nome, :descricao, :ativo)';

        $stmt = $this->conn->prepare($query);

        // Limpar os dados
        $this->nome = trim($this->nome);
        $this->descricao = trim($this->descricao);
        $this->ativo = $this->ativo ? 1 : 0;

        // Fazer o bind dos parâmetros
        $stmt->bindParam(':nome', $this->nome);
        $stmt->bindParam(':descricao', $this->descricao);
        $stmt->bindParam(':ativo', $this->ativo);

        if ($stmt->execute()) {
            $this->id = $this->conn->lastInsertId();

            return true;
        }

        return false;
    }

    // Atualizar categoria
    public function atualizar()
    {
        $query = 'UPDATE ' . $this->table_name . ' 
                  SET nome = :nome, descricao = :descricao, ativo = :ativo 
                  WHERE id = :id';

        $stmt = $this->conn->prepare($query);

        // Limpar os dados
        $this->nome = trim($this->nome);
        $this->descricao = trim($this->descricao);
        $this->ativo = $this->ativo ? 1 : 0;
        $this->id = intVal($this->id);

        // Fazer o bind dos parâmetros
        $stmt->bindParam(':nome', $this->nome);
        $stmt->bindParam(':descricao', $this->descricao);
        $stmt->bindParam(':ativo', $this->ativo);
        $stmt->bindParam(':id', $this->id, PDO::PARAM_INT);

        return $stmt->execute();
    }

    // Deletar categoria (soft delete - marca como inativo)
    public function deletar()
    {
        $query = 'UPDATE ' . $this->table_name . ' 
                  SET ativo = 0 
                  WHERE id = :id';

        $stmt = $this->conn->prepare($query);
        $this->id = intVal($this->id, PDO::PARAM_INT);
        $stmt->bindParam(':id', $this->id, PDO::PARAM_INT);

        return $stmt->execute();
    }
}
