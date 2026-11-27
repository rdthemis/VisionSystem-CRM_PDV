// frontend/src/hooks/useSessionTimeout.js

import { useEffect, useCallback, useRef } from 'react';
import { apiService } from '../services/apiService';
import Logger from '../utils/Logger';

// Eventos que resetam o contador de inatividade
const ACTIVITY_EVENTS = ['mousedown', 'keydown', 'scroll', 'touchstart'];

// Intervalo mínimo entre resets do timer (evita recriar os setTimeout a cada pixel de scroll/mousemove)
const DEBOUNCE_MS = 1000;

export const useSessionTimeout = (timeoutMinutes = 60) => {
    const timeoutRef = useRef(null);
    const warningRef = useRef(null);
    const lastResetRef = useRef(0);

    const logout = useCallback(async () => {
        try {
            // apiService.logout() já revoga a sessão no backend (via cookie),
            // limpa o localStorage e redireciona para /login.
            await apiService.logout();
        } catch (error) {
            Logger.error('Erro ao fazer logout por inatividade:', { erro: error });
        }
    }, []);

    const clearTimers = useCallback(() => {
        if (timeoutRef.current) clearTimeout(timeoutRef.current);
        if (warningRef.current) clearTimeout(warningRef.current);
    }, []);

    const startTimers = useCallback(() => {
        clearTimers();

        // Aviso 2 minutos antes (não bloqueia a thread como window.confirm)
        const warningMs = Math.max((timeoutMinutes - 2) * 60 * 1000, 0);
        warningRef.current = setTimeout(() => {
            Logger.info('Sessão expira em 2 minutos por inatividade', { info: 'aviso de sessão' });
        }, warningMs);

        // Timeout final
        timeoutRef.current = setTimeout(() => {
            Logger.info('Sessão expirada por inatividade', { info: 'logout automático' });
            logout();
        }, timeoutMinutes * 60 * 1000);
    }, [timeoutMinutes, logout, clearTimers]);

    const resetTimeout = useCallback(() => {
        const now = Date.now();
        if (now - lastResetRef.current < DEBOUNCE_MS) {
            return;
        }
        lastResetRef.current = now;
        startTimers();
    }, [startTimers]);

    useEffect(() => {
        ACTIVITY_EVENTS.forEach(event => {
            document.addEventListener(event, resetTimeout, { passive: true });
        });

        // Volta a contar do zero quando a aba/computador acorda de segundo plano,
        // em vez de confiar apenas em timers que podem não disparar durante o sleep
        const handleVisibility = () => {
            if (document.visibilityState === 'visible') {
                startTimers();
            }
        };
        document.addEventListener('visibilitychange', handleVisibility);

        startTimers(); // Iniciar contagem

        return () => {
            ACTIVITY_EVENTS.forEach(event => {
                document.removeEventListener(event, resetTimeout);
            });
            document.removeEventListener('visibilitychange', handleVisibility);
            clearTimers();
        };
    }, [resetTimeout, startTimers, clearTimers]);
};