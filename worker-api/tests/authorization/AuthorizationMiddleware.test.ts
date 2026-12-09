import assert from 'assert';
import supertest from 'supertest';
import { createClients, IClients, init, IServices } from '../../src';
import { ORCHESTY_API_KEY } from '../../src/authorization/AuthorizationMiddleware';

let clients: IClients;
let services: IServices;

describe('Tests for TestBatch', () => {
    beforeAll(async () => {
        clients = createClients();
        services = await init(clients);
    });

    afterAll(async () => {
        await clients.loki.close();
        await clients.mongo.disconnect();
    });

    it('status - /', async () => {
        const resp = await supertest(services.app).get('/');
        assert.equal(resp.statusCode, 200);
        assert.deepEqual(resp.body, { mongo: { connected: true } });
    });

    it('status - /status', async () => {
        const resp = await supertest(services.app).get('/status?filter={"ids":["test"]}');
        assert.equal(resp.statusCode, 200);
        assert.deepEqual(resp.body, { mongo: { connected: true } });
    });

    it('non-exist path', async () => {
        const resp = await supertest(services.app).get('/random').set(ORCHESTY_API_KEY, 'abc');
        assert.equal(resp.statusCode, 401);
        assert.deepEqual(resp.body, { message: 'Bad scopes' });
    });

    it('bad credentials', async () => {
        const resp = await supertest(services.app).get('/metrics/monolith').set(ORCHESTY_API_KEY, 'abc');
        assert.equal(resp.statusCode, 401);
        assert.deepEqual(resp.body, { message: 'Bad credentials' });
    });
});
