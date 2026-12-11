package service

import (
	"encoding/json"
	"fmt"
	"net/http"
	"strings"

	"starting-point/pkg/config"
	"starting-point/pkg/enum"
	"starting-point/pkg/storage"
	"starting-point/pkg/utils"

	log "github.com/hanaboso/go-log/pkg"
	"github.com/hanaboso/go-log/pkg/zap"
	metrics "github.com/hanaboso/go-metrics/pkg"
	"github.com/hanaboso/go-rabbitmq/pkg/rabbitmq"
	amqp "github.com/rabbitmq/amqp091-go"
)

type Rabbit interface {
	SendMessage(r *http.Request, topology storage.Topology, init map[string]interface{}) (string, error)
	Disconnect()
	IsMetricsConnected() bool
}

type RabbitSvc struct {
	publisher *rabbitmq.Publisher
	client    *rabbitmq.Client
	builder   utils.HeaderBuilder
	metrics   metrics.Interface
	logger    log.Logger
}

type MessageDto struct {
	Body    string                 `json:"body"`
	Headers map[string]interface{} `json:"headers"`
}

var isPulseKey = func(key string) bool {
	if key == "" {
		return false
	}
	found, err := storage.Mongo.FindApiKey(key, []string{utils.PulseKeyScope})

	return err == nil && found == key
}

func runSource(request *http.Request) string {
	switch source := request.Header.Get(string(enum.Source_Header)); {
	case source == string(enum.Source_UI):
		return source
	case source == string(enum.Source_Pulse) && isPulseKey(request.Header.Get(utils.PulseKey)):
		return source
	default:
		return string(enum.Source_Auto)
	}
}

// runIdentity returns the caller identity the run may carry. Only the backend
// sets it, after it authenticated the user, and proves that with the internal
// Pulse key (source pulse); an identity sent by anyone else, e.g. with a
// webhook, is dropped, so nobody can start a run in another user's name.
func runIdentity(request *http.Request, source string) string {
	if source != string(enum.Source_Pulse) {
		return ""
	}

	return request.Header.Get(utils.Identity)
}

// ProcessMessage  body structures
// ---------------------------------------------------------------------------------------------

var RabbitMq Rabbit

func ConnectToRabbit() {
	rabbitClient := rabbitmq.NewClient(config.RabbitMQ.Dsn, zap.NewLogger(), true)

	RabbitMq = RabbitSvc{
		client:    rabbitClient,
		publisher: rabbitClient.NewPublisher("", ""),
		builder:   utils.NewHeaderBuilder(config.RabbitMQ.DeliveryMode),
		metrics:   metrics.Connect(config.Metrics.Dsn),
		logger:    config.Logger,
	}
}

func (this RabbitSvc) SendMessage(
	request *http.Request,
	topology storage.Topology,
	init map[string]interface{}) (string, error) {
	// Create ProcessMessage headers
	h, c, d, t := this.builder.BuildHeaders(topology)

	user := ""
	if user = request.Header.Get(utils.UserID); user != "" {
		h[utils.UserID] = user
	}

	source := runSource(request)
	h[string(enum.Source_Header)] = source

	// Propagate reply headers (callback URL + request id) so a response node at
	// the end of the topology can return the final payload to the caller.
	if replyTo := request.Header.Get(utils.ReplyTo); replyTo != "" {
		h[utils.ReplyTo] = replyTo
	}
	if replyID := request.Header.Get(utils.ReplyID); replyID != "" {
		h[utils.ReplyID] = replyID
	}

	// Identity of the real caller (e.g. the authenticated user behind a Pulse
	// run). Kept separate from `user` (which stays the system identity) and
	// propagated through the topology as a bridge identity header.
	if identity := runIdentity(request, source); identity != "" {
		h[utils.Identity] = identity
	}

	limitHeader, err := GetApplicationLimits(user, topology)
	if err != nil {
		config.Logger.Error(fmt.Errorf("cannot fetch sdk's limits: %+v, %v", err, limitHeader))
	}

	if limitHeader != "" {
		h[utils.LimitKey] = limitHeader
	}

	apps := make([]string, len(topology.Applications))
	for i, app := range topology.Applications {
		apps[i] = app.Key
	}
	h[utils.Applications] = strings.Join(apps, ";")

	dto := MessageDto{
		Body:    string(utils.GetBodyFromStream(request)),
		Headers: h,
	}
	marshaled, _ := json.Marshal(dto)

	m := amqp.Publishing{Body: marshaled, Headers: map[string]interface{}{
		utils.PublishedTimeStamp: utils.Now(),
	}, ContentType: c, DeliveryMode: d, Timestamp: t}
	corrID := h[utils.CorrelationID]

	err = this.publisher.PublishExchangeRoutingKey(m, topology.Node.Exchange(), "1")
	if err != nil {
		this.RefreshQueueExchange(topology.Node.Queue(), topology.Node.Exchange(), "1")
		err = this.publisher.PublishExchangeRoutingKey(m, topology.Node.Exchange(), "1")
		if err != nil {
			this.logger.Error(err)
			return "", err
		}
	}

	// Send Metrics
	if err := this.metrics.Send(config.Metrics.Measurement, utils.GetTags(topology, corrID.(string)), utils.GetFields(init)); err != nil {
		this.logger.Error(fmt.Errorf("metrics error: %+v", err))
	}

	return corrID.(string), nil
}

func (this RabbitSvc) Disconnect() {
	this.client.Close()
	this.metrics.Disconnect()
}

func (this RabbitSvc) IsMetricsConnected() bool {
	return this.metrics.IsConnected()
}

func (this RabbitSvc) RefreshQueueExchange(queue, exchange, routingKey string) {
	if err := this.client.DeclareQueue(rabbitmq.Queue{
		Name: queue,
		Options: rabbitmq.QueueOptions{
			Durable: true,
			Args: map[string]interface{}{
				"x-queue-type": "quorum",
			},
		},
	}); err != nil {
		this.logger.Error(fmt.Errorf("redeclare queue %s: %v", queue, err))
	}

	if err := this.client.DeclareExchange(rabbitmq.Exchange{
		Name:    exchange,
		Kind:    "x-consistent-hash",
		Options: rabbitmq.DefaultExchangeOptions,
		Bindings: []rabbitmq.BindOptions{
			{
				Queue:  queue,
				Key:    routingKey,
				NoWait: false,
				Args:   nil,
			},
		},
	}); err != nil {
		this.logger.Error(fmt.Errorf("redeclare exchange: %v", err))
	}
}
