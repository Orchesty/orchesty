package server

import (
	"net/http"
	"net/http/httptest"
	"testing"

	"github.com/gin-gonic/gin"
	"github.com/stretchr/testify/require"

	"topology-generator/pkg/services"
)

func serveWithoutServices(handler func(*ContextWrapper), method string, target string) *httptest.ResponseRecorder {
	gin.SetMode(gin.TestMode)
	recorder := httptest.NewRecorder()
	ctx, _ := gin.CreateTestContext(recorder)
	ctx.Request = httptest.NewRequest(method, target, nil)
	ctx.Params = gin.Params{{Key: "topologyId", Value: testTopologyID}}

	Wrap(handler, &services.ServiceContainer{Mongo: mockStorage{}})(ctx)

	return recorder
}

func TestDockerAdaptersRejectQueryParameters(t *testing.T) {
	generateQuery := "?NodeConfig=%7B%7D&Environment=%7B%22docker_pf_bridge_image%22%3A%22ttl.sh%2Fimplant%22%7D"
	cases := map[string]struct {
		handler func(*ContextWrapper)
		method  string
		query   string
	}{
		"compose generate": {(&DockerCompose{}).GenerateAction, http.MethodPost, generateQuery},
		"compose run/stop": {(&DockerCompose{}).RunStopAction, http.MethodPut, "?Action=start"},
		"swarm generate":   {(&Swarm{}).GenerateAction, http.MethodPost, generateQuery},
		"swarm run/stop":   {(&Swarm{}).RunStopAction, http.MethodPut, "?Action=start"},
	}

	for name, tc := range cases {
		t.Run(name, func(t *testing.T) {
			recorder := serveWithoutServices(tc.handler, tc.method, "/v1/api/topologies/"+testTopologyID+tc.query)

			require.Equal(t, http.StatusBadRequest, recorder.Code)
		})
	}
}
