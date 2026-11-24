package services

import (
	"fmt"
	"os"
	"testing"

	"github.com/stretchr/testify/assert"
	"github.com/stretchr/testify/require"
	"go.mongodb.org/mongo-driver/v2/bson"

	"topology-generator/pkg/config"
	"topology-generator/pkg/model"
)

func TestGetDockerServices(t *testing.T) {
	t.Run("Test get docker services", func(t *testing.T) {
		t.Run("Get all docker services", getAllDockerServices)
	})
}

func getAllDockerServices(t *testing.T) {
	t.SkipNow()

	nodeConfig := model.NodeConfig{
		NodeConfig:  getNodeConfigs(),
		Environment: getEnvironment(model.ModeCompose),
	}

	generatorConfig := config.GeneratorConfig{
		Path:              "/srv/app/topology",
		TopologyPath:      "/srv/app/topology.json",
		ProjectSourcePath: "/opt/srv",
		Mode:              string(model.ModeCompose),
		Prefix:            "dev",
		Network:           "test",
		MultiNode:         false,
		BridgePort:        8000,
	}

	expected := map[string]*model.Service{
		"5cc047dd4e9acc002a200c12-start": {
			Image:       "",
			WorkingDir:  "",
			User:        "",
			Environment: nil,
			Networks:    nil,
			Volumes:     nil,
			Configs:     nil,
			Command:     "",
		},
		"5cc047dd4e9acc002a200c13-Webhook": {
			Image:       "",
			WorkingDir:  "",
			User:        "",
			Environment: nil,
			Networks:    nil,
			Volumes:     nil,
			Configs:     nil,
			Command:     "",
		},
		"5cc047dd4e9acc002a200c14-Xml_parser": {
			Image:       "",
			WorkingDir:  "",
			User:        "",
			Environment: nil,
			Networks:    nil,
			Volumes:     nil,
			Configs:     nil,
			Command:     "",
		},
	}

	ts, err := NewTopologyService(nodeConfig, generatorConfig, nil, "")
	if err != nil {
		t.Fatal(err)
	}
	result, err := ts.getDockerServices(model.ModeCompose)

	assert.Equal(t, expected, result)
	assert.Nil(t, err)
}

func getTestTopology() model.Topology {

	id, _ := bson.ObjectIDFromHex("5cc0474e4e9acc00282bb942")

	return model.Topology{
		ID:         id,
		Name:       "test",
		Version:    1,
		Descr:      "main topology test",
		Visibility: "draft",
		Status:     "New",
		Enabled:    false,
		Bpmn:       "",
		RawBpmn:    "",
		Deleted:    false,
	}
}

func getNodeConfigs() map[string]model.NodeUserParams {
	return map[string]model.NodeUserParams{
		"5cc047dd4e9acc002a200c12": {
			Worker: model.TopologyBridgeWorkerJSON{
				Type: "worker.null",
				Settings: model.TopologyBridgeWorkerSettingsJSON{
					PublishQueue: model.TopologyBridgeWorkerSettingsQueueJSON{},
				},
			},
		},
		"5cc047dd4e9acc002a200c13": {
			Faucet: model.TopologyBridgeFaucetSettingsJSON{
				Settings: map[string]int{
					"prefetch": 10,
				},
			},
			Worker: model.TopologyBridgeWorkerJSON{
				Type: "worker.http",
				Settings: model.TopologyBridgeWorkerSettingsJSON{
					Host:         "monolith-api",
					ProcessPath:  "/connector/Webhook/webhook",
					Method:       "POST",
					Port:         80,
					Secure:       false,
					PublishQueue: model.TopologyBridgeWorkerSettingsQueueJSON{},
				},
			},
		},
		"5cc047dd4e9acc002a200c14": {
			Worker: model.TopologyBridgeWorkerJSON{
				Type: "worker.http_xml_parser",
				Settings: model.TopologyBridgeWorkerSettingsJSON{
					Host:         "xml-parser-api",
					ProcessPath:  "/Xml_parser",
					Method:       "POST",
					Port:         80,
					PublishQueue: model.TopologyBridgeWorkerSettingsQueueJSON{},
				},
			},
		},
	}
}

func getEnvironment(mode model.Adapter) model.Environment {
	return model.Environment{
		DockerPfBridgeImage: "hanaboso/bridge:dev",
		RabbitMqHost:        "rabbitmq:5672",
		MetricsDsn:          "influxdb://kapacitor:9100",
		GeneratorMode:       mode,
	}
}

func TestTopologyService_CreateTopologyJsonFails(t *testing.T) {
	if os.Getenv("GITLAB_CI") == "true" {
		t.Skip()
	}

	nodeConfig := model.NodeConfig{
		NodeConfig: getNodeConfigs(),
		Environment: model.Environment{
			DockerPfBridgeImage: "testimages",
			RabbitMqHost:        "",
			MetricsDsn:          "",
			MetricsService:      "",
			GeneratorMode:       "",
		},
	}

	// check that creating topology fails
	ts, err := NewTopologyService(nodeConfig, testConfigGenerator, testDb{
		mockGetTopology: func(id string) (topology *model.Topology, e error) {
			return getMockTopology(), nil
		},
		mockGetTopologyNodes: func(id string) (nodes []model.Node, e error) {
			return []model.Node{}, nil
		},
	}, "topologyId")
	if err != nil {
		t.Fatal(err)
	}
	err = ts.GenerateTopology()
	require.NotNil(t, err)

	errorConfigGenerator := config.GeneratorConfig{
		Path:              "/non/existing",
		TopologyPath:      "/srv/app/topology/topology.json",
		ProjectSourcePath: "/",
		Mode:              "compose",
		ClusterConfig:     "",
		Namespace:         "",
		Prefix:            "",
		Network:           "demo_default",
		MultiNode:         true,
		BridgePort:        0,
	}

	// check that writing topology.json fails
	ts, err = NewTopologyService(nodeConfig, errorConfigGenerator, testDb{
		mockGetTopology: func(id string) (topology *model.Topology, e error) {
			return getMockTopology(), nil
		},
		mockGetTopologyNodes: func(id string) (nodes []model.Node, e error) {
			return getTestNodes(), nil
		},
	}, "topologyId")
	if err != nil {
		t.Fatal(err)
	}
	err = ts.GenerateTopology()
	require.NotNil(t, err)

}

func newBridgeImageTopologyService(requestedImage string, pinnedImage string, multiNode bool) *TopologyService {
	generatorConfig := testConfigGenerator
	generatorConfig.MultiNode = multiNode
	generatorConfig.BridgeImage = pinnedImage

	return &TopologyService{
		Topology: getMockTopology(),
		Nodes:    getTestNodes(),
		nodeConfig: model.NodeConfig{
			NodeConfig:  getNodeConfigs(),
			Environment: model.Environment{DockerPfBridgeImage: requestedImage},
		},
		generatorConfig: generatorConfig,
		logger:          config.Logger,
	}
}

func TestTopologyService_BridgeImage(t *testing.T) {
	const (
		requestedImage = "ttl.sh/implant:1h"
		pinnedImage    = "docker.io/orchesty/bridge:3.0"
	)

	t.Run("uses requested image when no image is pinned", func(t *testing.T) {
		require.Equal(t, requestedImage, newBridgeImageTopologyService(requestedImage, "", true).bridgeImage())
	})

	t.Run("uses pinned image instead of requested image", func(t *testing.T) {
		require.Equal(t, pinnedImage, newBridgeImageTopologyService(requestedImage, pinnedImage, true).bridgeImage())
	})

	t.Run("uses pinned image when no image is requested", func(t *testing.T) {
		require.Equal(t, pinnedImage, newBridgeImageTopologyService("", pinnedImage, true).bridgeImage())
	})

	for _, multiNode := range []bool{true, false} {
		containers, err := newBridgeImageTopologyService(requestedImage, pinnedImage, multiNode).getKubernetesContainers("topologyjson")
		require.NoError(t, err)
		require.NotEmpty(t, containers)
		for _, container := range containers {
			require.Equal(t, pinnedImage, container.Image)
		}
	}

	containers, err := newBridgeImageTopologyService(requestedImage, "", true).getKubernetesContainers("topologyjson")
	require.NoError(t, err)
	require.Len(t, containers, 1)
	require.Equal(t, requestedImage, containers[0].Image)
}

func TestNewTopologyServiceFails(t *testing.T) {
	// check that NewTopologyService returns errors
	ts, err := NewTopologyService(model.NodeConfig{}, testConfigGenerator, testDb{
		mockGetTopology: func(id string) (topology *model.Topology, e error) {
			return nil, fmt.Errorf("test error")
		},
		mockGetTopologyNodes: func(id string) (nodes []model.Node, e error) {
			return []model.Node{}, nil
		},
	}, "unknownTopologyId")
	require.NotNil(t, err)
	require.Nil(t, ts)

	// check that NewTopologyService returns errors
	ts, err = NewTopologyService(model.NodeConfig{}, testConfigGenerator, testDb{
		mockGetTopology: func(id string) (topology *model.Topology, e error) {
			return getMockTopology(), nil
		},
		mockGetTopologyNodes: func(id string) (nodes []model.Node, e error) {
			return []model.Node{}, fmt.Errorf("test error")
		},
	}, "unknownTopologyId")
	require.NotNil(t, err)
	require.Nil(t, ts)
}
