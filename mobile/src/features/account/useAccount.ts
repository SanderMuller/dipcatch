import { useQuery } from '@tanstack/react-query';
import { api } from '../../api/client';
import { keptQuery } from '../../api/keptQuery';

export function useAccount() {
    return useQuery(keptQuery('me', api.account));
}
