package storage

import (
	"fmt"
	"starting-point/pkg/enum"
	"time"

	log "github.com/hanaboso/go-log/pkg"
	"github.com/hanaboso/go-mongodb"
	"go.mongodb.org/mongo-driver/v2/bson"
	"go.mongodb.org/mongo-driver/v2/mongo/options"
	"starting-point/pkg/config"
)

// MongoInterface represents MongoDB database interface
type MongoInterface interface {
	Connect()
	Disconnect()
	IsConnected() bool
	DropApiTokenCollection() error
	InsertApiToken(user string, scopes []string, key string) error
	FindApiKeyByUserAndScopes(user string, scopes []string) (string, error)
	FindApiKey(apiKey string, scopes []string) (string, error)
	HasSystemApiKey() (bool, error)
	FindNodeByID(nodeID, topologyID string, uiRun bool, allowedTypes []string) *Node
	FindNodeByName(nodeName, topologyID string) []Node
	FindTopologyByID(topologyID, nodeID string, uiRun bool, allowedTypes []string) *Topology
	FindTopologyByName(topologyName, nodeName string) *Topology
	FindTopologyByApplication(topologyName, nodeName, token string) (*Topology, *Webhook)
}

// MongoDefault represents default MongoDB implementation
type MongoDefault struct {
	connection       *mongodb.Connection
	log              log.Logger
	visibilityFilter bson.E
	enabledFilter    bson.E
	deletedFilter    bson.E
	versionSort      bson.D
}

// Mongo represents default MongoDB implementation
var Mongo MongoInterface

// CreateMongo creates default MongoDB implementation
func CreateMongo() {
	Mongo = &MongoDefault{
		visibilityFilter: bson.E{Key: "visibility", Value: "public"},
		enabledFilter:    bson.E{Key: "enabled", Value: true},
		deletedFilter:    bson.E{Key: "deleted", Value: false},
		versionSort:      bson.D{{Key: "version", Value: -1}},
		log:              config.Logger,
	}

	Mongo.Connect()
}

// Connect connects to database
func (m *MongoDefault) Connect() {
	m.log.Info("Connecting to MongoDB: %s", config.MongoDB.Dsn)

	m.connection = &mongodb.Connection{}
	m.connection.Connect(config.MongoDB.Dsn)

	m.log.Info("MongoDB successfully connected!")
}

// Disconnect disconnects from database
func (m *MongoDefault) Disconnect() {
	m.connection.Disconnect()
}

// IsConnected checks connection status
func (m *MongoDefault) IsConnected() bool {
	return m.connection.IsConnected()
}

func (m *MongoDefault) DropApiTokenCollection() error {
	context, cancel := m.connection.Context()
	defer cancel()

	err := m.connection.Database.Collection(config.MongoDB.ApiTokenColl).Drop(context)

	if err != nil {
		logMongoError(m.log, err, "Could not Drop ApiToken!")
	}

	return err
}

func (m *MongoDefault) InsertApiToken(user string, scopes []string, key string) error {
	context, cancel := m.connection.Context()
	defer cancel()

	_, err := m.connection.Database.
		Collection(config.MongoDB.ApiTokenColl).
		InsertOne(context, map[string]interface{}{"user": user, "scopes": scopes, "key": key})

	if err != nil {
		logMongoError(m.log, err, "Could not create ApiToken!")
	}

	return err
}

func (m *MongoDefault) FindApiKeyByUserAndScopes(user string, scopes []string) (string, error) {
	var apiToken ApiToken
	context, cancel := m.connection.Context()
	defer cancel()

	err := m.connection.Database.
		Collection(config.MongoDB.ApiTokenColl).
		FindOne(context, map[string]interface{}{"user": user, "scopes": scopes}).
		Decode(&apiToken)

	if err != nil {
		return "", err
	}

	return apiToken.Key, err
}

// FindApiKey returns the key when it belongs to a token with at least one of the scopes that has not expired
func (m *MongoDefault) FindApiKey(apiKey string, scopes []string) (string, error) {
	var apiToken ApiToken
	context, cancel := m.connection.Context()
	defer cancel()

	err := m.connection.Database.
		Collection(config.MongoDB.ApiTokenColl).
		FindOne(context, bson.D{
			{Key: "key", Value: apiKey},
			{Key: "scopes", Value: bson.D{{Key: "$in", Value: scopes}}},
			{Key: "$or", Value: bson.A{
				bson.D{{Key: "expireAt", Value: nil}},
				bson.D{{Key: "expireAt", Value: bson.D{{Key: "$gt", Value: time.Now()}}}},
			}},
		}).
		Decode(&apiToken)

	if err != nil {
		return "", err
	}

	return apiToken.Key, err
}

// HasSystemApiKey tells whether the instance has a system key, picked like the backend's
// ApiTokenRepository::findSystemToken(): the token marked as system, or a non-expiring system user key with worker:all
func (m *MongoDefault) HasSystemApiKey() (bool, error) {
	context, cancel := m.connection.Context()
	defer cancel()

	count, err := m.connection.Database.
		Collection(config.MongoDB.ApiTokenColl).
		CountDocuments(context, bson.D{{Key: "$or", Value: bson.A{
			bson.D{{Key: "system", Value: true}},
			bson.D{
				{Key: "expireAt", Value: nil},
				{Key: "scopes", Value: "worker:all"},
				{Key: "user", Value: "orchesty"},
			},
		}}}, options.Count().SetLimit(1))

	return count > 0, err
}

// FindNodeByID finds node by id
func (m *MongoDefault) FindNodeByID(nodeID, topologyID string, uiRun bool, allowedTypes []string) *Node {
	var node Node
	innerContext, cancel := m.connection.Context()
	defer cancel()

	innerNodeID, err := bson.ObjectIDFromHex(nodeID)
	if err != nil {
		m.log.Warn("Node ID '%s' is not valid MongoDB ID.", nodeID)

		return nil
	}

	filter := bson.D{
		{Key: "_id", Value: innerNodeID},
		{Key: "topology", Value: topologyID},
		{Key: "type", Value: bson.M{"$in": allowedTypes}},
		m.deletedFilter,
	}

	if !uiRun {
		filter = append(filter, m.enabledFilter)
	}

	err = m.connection.Database.Collection(config.MongoDB.NodeColl).FindOne(innerContext, filter).Decode(&node)
	if err != nil {
		logMongoError(m.log, err, fmt.Sprintf("Node with key '%s' not found.", nodeID))

		return nil
	}

	return &node
}

// FindNodeByName finds node by name
func (m *MongoDefault) FindNodeByName(nodeName, topologyID string) []Node {
	var node Node
	var nodes []Node
	innerContext, cancel := m.connection.Context()
	defer cancel()

	cursor, err := m.connection.Database.Collection(config.MongoDB.NodeColl).Find(innerContext, bson.D{
		{Key: "name", Value: nodeName},
		{Key: "topology", Value: topologyID},
		{Key: "type", Value: bson.M{"$in": enum.NodeType_StartEvents}},
		m.enabledFilter,
		m.deletedFilter,
	})
	if err != nil {
		logMongoError(m.log, err, fmt.Sprintf("Node with name '%s' not found.", nodeName))

		return nodes
	}

	defer func() {
		_ = cursor.Close(nil)
	}()

	for cursor.Next(nil) {
		err = cursor.Decode(&node)

		if err != nil {
			m.log.Error(fmt.Errorf("node with name '%s' decode error: %s", nodeName, err.Error()))

			return nil
		}

		nodes = append(nodes, node)
	}

	return nodes
}

// FindTopologyByID finds topology by ID
func (m *MongoDefault) FindTopologyByID(topologyID, nodeID string, uiRun bool, allowedTypes []string) *Topology {
	var topology Topology
	innerContext, cancel := m.connection.Context()
	defer cancel()

	innerTopologyID, err := bson.ObjectIDFromHex(topologyID)
	if err != nil {
		m.log.Warn("Topology ID '%s' is not valid MongoDB ID.", topologyID)

		return nil
	}

	var filters = bson.D{
		{Key: "_id", Value: innerTopologyID},
		m.visibilityFilter,
		m.deletedFilter,
	}
	if !uiRun {
		filters = append(filters, m.enabledFilter)
	}

	err = m.connection.Database.Collection(config.MongoDB.TopologyColl).FindOne(innerContext, filters).Decode(&topology)
	if err != nil {
		logMongoError(m.log, err, fmt.Sprintf("Topology with key '%s' not found.", topologyID))

		return nil
	}

	topology.Node = m.FindNodeByID(nodeID, topologyID, uiRun, allowedTypes)

	return &topology
}

// FindTopologyByName finds topology by name
func (m *MongoDefault) FindTopologyByName(topologyName, nodeName string) *Topology {
	var topology Topology
	innerContext, cancel := m.connection.Context()
	defer cancel()

	cursor, err := m.connection.Database.Collection(config.MongoDB.TopologyColl).Find(innerContext, bson.D{
		{Key: "name", Value: topologyName},
		m.visibilityFilter,
		m.enabledFilter,
		m.deletedFilter,
	}, options.Find().SetSort(m.versionSort).SetLimit(1))
	if err != nil {
		logMongoError(m.log, err, fmt.Sprintf("Topology with name '%s' not found.", topologyName))
	}

	defer func() {
		_ = cursor.Close(nil)
	}()

	if cursor.Next(nil) {
		err = cursor.Decode(&topology)
		if err != nil {
			m.log.Error(fmt.Errorf("topology with name '%s' decode error: %s", topologyName, err.Error()))

			return nil
		}

		nodes := m.FindNodeByName(nodeName, topology.ID.Hex())
		if len(nodes) > 0 {
			topology.Node = &nodes[0]
			return &topology
		}
	}

	return nil
}

// FindTopologyByApplication finds topology by application
func (m *MongoDefault) FindTopologyByApplication(topologyName, nodeName, token string) (*Topology, *Webhook) {
	var webhook Webhook
	innerContext, cancel := m.connection.Context()
	defer cancel()

	err := m.connection.Database.Collection(config.MongoDB.WebhookColl).FindOne(innerContext, bson.D{
		{Key: "topology", Value: topologyName},
		{Key: "node", Value: nodeName},
		{Key: "token", Value: token},
		{Key: "unsubscribeFailed", Value: bson.M{"$ne": true}},
	}).Decode(&webhook)

	if err != nil {
		logMongoError(m.log, err, fmt.Sprintf("Webhook with token '%s' decode error: %s", token, err.Error()))

		return nil, nil
	}

	topology := m.FindTopologyByName(topologyName, nodeName)

	return topology, &webhook
}

func logMongoError(log log.Logger, err error, content string) {
	if err.Error() == "mongo: no documents in result" {
		log.Warn(content)
	} else {
		log.Error(fmt.Errorf("unexpected MongoDB error: %s", err.Error()))
	}
}
