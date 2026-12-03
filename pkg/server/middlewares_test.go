package server

import (
	"errors"
	"net/http"
	"net/http/httptest"
	"testing"

	"github.com/gin-gonic/gin"
	"github.com/stretchr/testify/require"

	"topology-generator/pkg/services"
)

type mockApiKeys struct {
	key   string
	err   error
	calls int
}

func (m *mockApiKeys) SystemApiKey() (string, error) {
	m.calls++

	return m.key, m.err
}

func newAuthEngine(apiKeys *mockApiKeys) *gin.Engine {
	gin.SetMode(gin.TestMode)
	r := gin.New()
	var svc services.ApiKeySvc
	if apiKeys != nil {
		svc = apiKeys
	}
	r.Use(apiKeyAuth(svc))
	r.GET("/topologies/:topologyId", func(c *gin.Context) { c.Status(http.StatusOK) })

	return r
}

func callAuth(r *gin.Engine, header string) int {
	req := httptest.NewRequest(http.MethodGet, "/topologies/"+testTopologyID, nil)
	if header != "" {
		req.Header.Set(ApiKeyHeader, header)
	}
	w := httptest.NewRecorder()
	r.ServeHTTP(w, req)

	return w.Code
}

func TestApiKeyAuth(t *testing.T) {
	apiKeys := &mockApiKeys{key: "system-key"}
	r := newAuthEngine(apiKeys)

	require.Equal(t, http.StatusOK, callAuth(r, "system-key"))
	require.Equal(t, http.StatusUnauthorized, callAuth(r, ""))
	require.Equal(t, http.StatusUnauthorized, callAuth(r, "worker-key"))
	require.Equal(t, http.StatusUnauthorized, callAuth(r, "system-key "))
}

func TestApiKeyAuthReadsRotatedKey(t *testing.T) {
	apiKeys := &mockApiKeys{key: "old-key"}
	r := newAuthEngine(apiKeys)

	require.Equal(t, http.StatusOK, callAuth(r, "old-key"))

	apiKeys.key = "new-key"
	require.Equal(t, http.StatusUnauthorized, callAuth(r, "old-key"))
	require.Equal(t, http.StatusOK, callAuth(r, "new-key"))
	require.Equal(t, 3, apiKeys.calls)
}

func TestApiKeyAuthWithoutSystemKey(t *testing.T) {
	r := newAuthEngine(&mockApiKeys{})

	require.Equal(t, http.StatusOK, callAuth(r, ""))
}

func TestApiKeyAuthStorageError(t *testing.T) {
	r := newAuthEngine(&mockApiKeys{err: errors.New("mongo down")})

	require.Equal(t, http.StatusInternalServerError, callAuth(r, "system-key"))
}

func TestApiKeyAuthNotConfigured(t *testing.T) {
	r := newAuthEngine(nil)

	require.Equal(t, http.StatusInternalServerError, callAuth(r, "system-key"))
}
