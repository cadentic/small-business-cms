import { buildLlms } from '../utils/llms';

export default defineEventHandler(async (event) => {
    setHeader(event, 'Content-Type', 'text/plain; charset=utf-8');

    return buildLlms(event, false);
});
