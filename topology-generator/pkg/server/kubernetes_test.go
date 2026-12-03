package server

import (
	"encoding/json"
	"io"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"

	"github.com/gin-gonic/gin"
	"github.com/stretchr/testify/require"
	"go.mongodb.org/mongo-driver/v2/bson"
	coreV1 "k8s.io/api/core/v1"

	"topology-generator/pkg/model"
	"topology-generator/pkg/services"
)

const testTopologyID = "5dc0474e4e9acc00282bb942"

type mockKubernetes struct {
	services.KubernetesSvc
	containers    []coreV1.Container
	generateCalls int
	runStopCalls  int
}

func (m *mockKubernetes) Info(string) ([]coreV1.Container, error) {
	return m.containers, nil
}

func (m *mockKubernetes) Generate(*services.TopologyService) error {
	m.generateCalls++

	return nil
}

func (m *mockKubernetes) RunStop(string, services.StorageSvc, string) error {
	m.runStopCalls++

	return nil
}

type mockStorage struct{}

func (mockStorage) GetTopology(id string) (*model.Topology, error) {
	objectID, err := bson.ObjectIDFromHex(id)
	if err != nil {
		return nil, err
	}

	return &model.Topology{ID: objectID, Name: "test"}, nil
}

func (mockStorage) GetTopologyNodes(string) ([]model.Node, error) {
	return []model.Node{}, nil
}

func serveKubernetes(handler func(*ContextWrapper), kubernetes *mockKubernetes, method string, target string, body io.Reader) *httptest.ResponseRecorder {
	gin.SetMode(gin.TestMode)
	recorder := httptest.NewRecorder()
	ctx, _ := gin.CreateTestContext(recorder)
	ctx.Request = httptest.NewRequest(method, target, body)
	ctx.Params = gin.Params{{Key: "topologyId", Value: testTopologyID}}

	Wrap(handler, &services.ServiceContainer{Mongo: mockStorage{}, Kubernetes: kubernetes})(ctx)

	return recorder
}

func TestKubernetesGenerateActionRejectsQueryParameters(t *testing.T) {
	kubernetes := &mockKubernetes{}
	query := "?NodeConfig=%7B%7D&Environment=%7B%22docker_pf_bridge_image%22%3A%22ttl.sh%2Fimplant%22%7D"

	recorder := serveKubernetes((&Kubernetes{}).GenerateAction, kubernetes, http.MethodPost, "/v1/api/topologies/"+testTopologyID+query, nil)

	require.Equal(t, http.StatusBadRequest, recorder.Code)
	require.Equal(t, 0, kubernetes.generateCalls)
}

func TestKubernetesGenerateActionAcceptsJSONBody(t *testing.T) {
	kubernetes := &mockKubernetes{}
	body := strings.NewReader(`{"node_config":{},"environment":{"docker_pf_bridge_image":"docker.io/orchesty/bridge:3.0"}}`)

	recorder := serveKubernetes((&Kubernetes{}).GenerateAction, kubernetes, http.MethodPost, "/v1/api/topologies/"+testTopologyID, body)

	require.Equal(t, http.StatusOK, recorder.Code)
	require.Equal(t, 1, kubernetes.generateCalls)
}

func TestKubernetesRunStopActionRejectsQueryParameters(t *testing.T) {
	kubernetes := &mockKubernetes{}

	recorder := serveKubernetes((&Kubernetes{}).RunStopAction, kubernetes, http.MethodPut, "/v1/api/topologies/"+testTopologyID+"?Action=start", nil)

	require.Equal(t, http.StatusBadRequest, recorder.Code)
	require.Equal(t, 0, kubernetes.runStopCalls)
}

func TestKubernetesRunStopActionAcceptsJSONBody(t *testing.T) {
	kubernetes := &mockKubernetes{}

	recorder := serveKubernetes((&Kubernetes{}).RunStopAction, kubernetes, http.MethodPut, "/v1/api/topologies/"+testTopologyID, strings.NewReader(`{"action":"start"}`))

	require.Equal(t, http.StatusOK, recorder.Code)
	require.Equal(t, 1, kubernetes.runStopCalls)
}

func TestKubernetesInfoActionHidesEnvironment(t *testing.T) {
	kubernetes := &mockKubernetes{
		containers: []coreV1.Container{
			{
				Name:  "topology-" + testTopologyID,
				Image: "docker.io/orchesty/bridge:3.0",
				Env: []coreV1.EnvVar{
					{Name: "MONGODB_DSN", Value: "mongodb://instance:hidden-password@mongo/instance"},
					{Name: "ORCHESTY_API_KEY", Value: "hidden-api-key"},
				},
				EnvFrom: []coreV1.EnvFromSource{
					{SecretRef: &coreV1.SecretEnvSource{LocalObjectReference: coreV1.LocalObjectReference{Name: "hidden-secret"}}},
				},
			},
		},
	}

	recorder := serveKubernetes((&Kubernetes{}).InfoAction, kubernetes, http.MethodGet, "/v1/api/topologies/"+testTopologyID, nil)

	require.Equal(t, http.StatusOK, recorder.Code)
	require.NotContains(t, recorder.Body.String(), "MONGODB_DSN")
	require.NotContains(t, recorder.Body.String(), "hidden-password")
	require.NotContains(t, recorder.Body.String(), "hidden-api-key")
	require.NotContains(t, recorder.Body.String(), "hidden-secret")

	var response struct {
		DockerInfo []coreV1.Container `json:"docker-info"`
	}
	require.NoError(t, json.Unmarshal(recorder.Body.Bytes(), &response))
	require.Len(t, response.DockerInfo, 1)
	require.Equal(t, "docker.io/orchesty/bridge:3.0", response.DockerInfo[0].Image)
	require.Empty(t, response.DockerInfo[0].Env)
	require.Empty(t, response.DockerInfo[0].EnvFrom)
}
