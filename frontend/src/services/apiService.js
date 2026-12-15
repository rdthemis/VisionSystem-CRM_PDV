// frontend/src/services/apiService.js
import Logger from '../utils/Logger';

const API_BASE_URL = process.env.REACT_APP_API_URL || 'http://localhost:8000';

class ApiService {
    constructor() {
        this.authToken = null;
        // Promise da renovação de token em andamento (null quando nenhuma).
        // Ver refreshToken() para o porquê.
        this.refreshPromise = null;
    }

    /**
     * Configurar token de autenticação
     */
    setAuthToken(token) {
        this.authToken = token;
        if (token) {
            Logger.info('Token configurado', {info: "Token configurado"});
        } else {
            Logger.info('Token removido', {info: "Token removido"});
        }
    }

    /**
     * Obter headers com autenticação
     */
    getHeaders() {
        const headers = {
            'Content-Type': 'application/json',
        };

        const token = this.authToken || localStorage.getItem('token');
        
        if (token) {
            headers['Authorization'] = `Bearer ${token}`;
        }

        return headers;
    }

    /**
     * Requisição genérica. Em caso de 401 por token expirado, tenta renovar
     * o access token (via cookie httpOnly do refresh token) uma única vez
     * e repete a requisição original antes de desistir.
     */
    async request(endpoint, options = {}, isRetry = false) {
        const url = `${API_BASE_URL}${endpoint}`;

        const config = {
            method: options.method || 'GET',
            headers: {
                ...this.getHeaders(),
                ...options.headers,
            },
            mode: 'cors',
            credentials: 'include',
        };

        if (options.body && typeof options.body === 'object') {
            config.body = JSON.stringify(options.body);
        }

        try {
            Logger.info('  Requisição:', { info: config.method, url });

            const response = await fetch(url, config);
            const contentType = response.headers.get('content-type');

            // Verificar se é JSON
            if (!contentType || !contentType.includes('application/json')) {
                const text = await response.text();
                Logger.error('Resposta não é JSON:', { erro: text.substring(0, 200) });
                throw new Error(`Resposta não é JSON`);
            }

            const data = await response.json();

            // Token expirado: tenta renovar uma vez e repete a requisição original
            if (response.status === 401 && data.code === 'TOKEN_EXPIRED' && !isRetry) {
                Logger.info('Token expirado, renovando...', { info: 'Token expirado, renovando...' });
                try {
                    await this.refreshToken();
                    return this.request(endpoint, options, true);
                } catch (refreshError) {
                    // refreshToken() já faz logout se a renovação falhar
                    throw refreshError;
                }
            }

            if (!response.ok && !data.success) {
                throw new Error(data.message || `Erro HTTP: ${response.status}`);
            }

            return data;

        } catch (error) {
            Logger.error(' Erro na requisição:', { erro: error });
            throw error;
        }
    }

    /**
     * GET
     */
    async get(endpoint, params = {}) {
        let url = endpoint;

        if (Object.keys(params).length > 0) {
            const searchParams = new URLSearchParams();
            Object.keys(params).forEach(key => {
                if (params[key] !== null && params[key] !== undefined && params[key] !== '') {
                    searchParams.append(key, params[key]);
                }
            });

            if (searchParams.toString()) {
                url += '?' + searchParams.toString();
            }
        }

        return this.request(url, { method: 'GET' });
    }

    /**
     * POST
     */
    async post(endpoint, data = {}) {
        return this.request(endpoint, {
            method: 'POST',
            body: data,
        });
    }

    /**
     * PUT
     */
    async put(endpoint, data = {}) {
        return this.request(endpoint, {
            method: 'PUT',
            body: data,
        });
    }

    /**
     * DELETE
     */
    async delete(endpoint, data = null) {
        return this.request(endpoint, {
            method: 'DELETE',
            body: data,
        });
    }

    /**
     * LOGIN
     */
    async login(email, senha) {
        try {
            Logger.info('Tentando login:', { info: email });

            const resultado = await this.post('/auth/login', { email, senha });

            if (resultado.success && resultado.data) {
                // Extrair tokens (o refresh token não vem mais no JSON: o backend
                // já o envia em um cookie httpOnly próprio)
                const { accessToken, user } = resultado.data;

                if (accessToken) {
                    // Salvar no localStorage
                    localStorage.setItem('token', accessToken);
                    localStorage.setItem('user', JSON.stringify(user));

                    // Configurar token na classe
                    this.setAuthToken(accessToken);

                    Logger.info('Login bem-sucedido', { info: resultado.data });

                    return {
                        success: true,
                        message: 'Login realizado com sucesso',
                        data: { token: accessToken, usuario: user }
                    };
                }
            }

            return resultado;

        } catch (error) {
            Logger.error('❌Erro no login:', { erro: error });
            return {
                success: false,
                message: error.message || 'Erro ao fazer login'
            };
        }
    }

    /**
     * LOGOUT
     */
    async logout() {
        try {
            // O refresh token vai no cookie httpOnly (credentials: 'include'),
            // o backend lê e revoga de lá — não precisa mais mandar no corpo.
            await this.post('/auth/logout', {});
        } catch (error) {
            Logger.error('Erro no logout:', { erro: error });
        } finally {
            // Limpar dados locais
            localStorage.removeItem('token');
            localStorage.removeItem('user');
            this.setAuthToken(null);

            // Redirecionar
            window.location.href = '/login';
        }
    }

    /**
     * VERIFICAR TOKEN
     */
    async verifyToken() {
        try {
            const resultado = await this.get('/auth/me');
            return resultado;
        } catch (error) {
            Logger.error('Token inválido:', { erro: error });
            localStorage.removeItem('token');
            localStorage.removeItem('user');
            return { success: false, message: 'Token inválido' };
        }
    }

    /**
     * REFRESH TOKEN
     *
     * 🔧 FIX: quando o access token (15min) expira durante uso ativo, várias
     * requisições em paralelo (produtos, categorias, clientes, caixa...)
     * recebem 401 praticamente ao mesmo tempo. Antes, cada uma chamava este
     * método de forma independente — e como /auth/refresh ROTACIONA o
     * refresh token (revoga o usado e emite um novo), a primeira chamada
     * invalidava o cookie antigo antes das outras conseguirem usá-lo,
     * fazendo a 2ª/3ª renovação falhar e derrubar a sessão mesmo com o
     * usuário ativo no sistema. Agora, se já existe uma renovação em
     * andamento, todo mundo reaproveita a MESMA promise em vez de disputar
     * a rotação do refresh token.
     */
    async refreshToken() {
        if (this.refreshPromise) {
            return this.refreshPromise;
        }

        this.refreshPromise = this._executarRefreshToken();

        try {
            return await this.refreshPromise;
        } finally {
            this.refreshPromise = null;
        }
    }

    async _executarRefreshToken() {
        try {
            // O refresh token vem do cookie httpOnly, não precisa mandar nada no corpo
            const resultado = await this.post('/auth/refresh', {});

            if (resultado.success && resultado.data.accessToken) {
                const newToken = resultado.data.accessToken;
                localStorage.setItem('token', newToken);
                this.setAuthToken(newToken);

                Logger.info('Token renovado', { info: "Token renovado" });
                return newToken;
            }

            throw new Error('Erro ao renovar token');

        } catch (error) {
            Logger.error('Erro ao renovar token:', { erro: error }   );
            this.logout();
            throw error;
        }
    }
}

// Criar instância única
const apiService = new ApiService();

// Exportar
export { apiService };
export default apiService;