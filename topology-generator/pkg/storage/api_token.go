package storage

import (
	"errors"

	"go.mongodb.org/mongo-driver/v2/bson"
	"go.mongodb.org/mongo-driver/v2/mongo"
	"go.mongodb.org/mongo-driver/v2/mongo/options"
	"topology-generator/pkg/config"
)

const (
	systemUser      = "orchesty"
	workerAllScope  = "worker:all"
	apiTokenKeyName = "key"
)

type apiToken struct {
	Key string `bson:"key"`
}

// SystemApiKey returns the instance's system key (ORCHESTY_API_KEY) the backend sends to this API, or an empty
// string when the instance has none. It picks the same token as the backend's ApiTokenRepository::findSystemToken():
// the token marked as system, or the oldest non-expiring system user key with worker:all before the migration marks it
func (m *MongoDefault) SystemApiKey() (string, error) {
	key, err := m.findApiKey(bson.D{{Key: "system", Value: true}}, nil)
	if err != nil || key != "" {
		return key, err
	}

	return m.findApiKey(
		bson.D{
			{Key: "expireAt", Value: nil},
			{Key: "scopes", Value: workerAllScope},
			{Key: "user", Value: systemUser},
		},
		bson.D{{Key: "created", Value: 1}},
	)
}

func (m *MongoDefault) findApiKey(filter bson.D, sort bson.D) (string, error) {
	innerContext, cancel := m.mongo.Context()
	defer cancel()

	opts := options.FindOne().SetProjection(bson.D{{Key: apiTokenKeyName, Value: 1}})
	if sort != nil {
		opts.SetSort(sort)
	}

	var token apiToken
	err := m.mongo.Database.Collection(config.Mongo.ApiToken).FindOne(innerContext, filter, opts).Decode(&token)
	if errors.Is(err, mongo.ErrNoDocuments) {
		return "", nil
	}
	if err != nil {
		m.logContext(nil).Error(err)

		return "", err
	}

	return token.Key, nil
}
