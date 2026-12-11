package router

import (
	"errors"
	"net/http"
	"net/http/httptest"
	"testing"

	"starting-point/pkg/storage"
	"starting-point/pkg/utils"
)

// authMongoMock knows the valid run keys and whether the instance has a system key
type authMongoMock struct {
	*storage.MongoDefault
	keys      map[string]bool
	systemKey bool
	err       error
}

func (m *authMongoMock) FindApiKey(apiKey string, _ []string) (string, error) {
	if m.err != nil {
		return "", m.err
	}
	if m.keys[apiKey] {
		return apiKey, nil
	}

	return "", errors.New("mongo: no documents in result")
}

func (m *authMongoMock) HasSystemApiKey() (bool, error) {
	return m.systemKey, m.err
}

func TestAuthorizationHandler(t *testing.T) {
	original := storage.Mongo
	t.Cleanup(func() { storage.Mongo = original })

	for name, test := range map[string]struct {
		mongo  *authMongoMock
		method string
		header string
		key    string
		want   int
	}{
		"valid key": {
			mongo:  &authMongoMock{keys: map[string]bool{"run-key": true}, systemKey: true},
			header: utils.OrchestyApiKey, key: "run-key", want: http.StatusOK,
		},
		"valid key in Authorization": {
			mongo:  &authMongoMock{keys: map[string]bool{"run-key": true}, systemKey: true},
			header: "Authorization", key: "run-key", want: http.StatusOK,
		},
		"missing key": {
			mongo: &authMongoMock{keys: map[string]bool{"run-key": true}, systemKey: true},
			want:  http.StatusUnauthorized,
		},
		"unknown, expired or out of scope key": {
			mongo:  &authMongoMock{keys: map[string]bool{"run-key": true}, systemKey: true},
			header: utils.OrchestyApiKey, key: "guess", want: http.StatusUnauthorized,
		},
		"instance without a system key": {
			mongo: &authMongoMock{},
			want:  http.StatusOK,
		},
		"database error": {
			mongo:  &authMongoMock{err: errors.New("connection refused")},
			header: utils.OrchestyApiKey, key: "run-key", want: http.StatusUnauthorized,
		},
		"CORS preflight": {
			mongo:  &authMongoMock{systemKey: true},
			method: http.MethodOptions, want: http.StatusOK,
		},
	} {
		t.Run(name, func(t *testing.T) {
			storage.Mongo = test.mongo

			method := test.method
			if method == "" {
				method = http.MethodPost
			}
			r := httptest.NewRequest(method, "/topologies/a/nodes/b/run", nil)
			if test.header != "" {
				r.Header.Set(test.header, test.key)
			}

			w := httptest.NewRecorder()
			authorizationHandler(http.HandlerFunc(func(w http.ResponseWriter, _ *http.Request) {
				w.WriteHeader(http.StatusOK)
			})).ServeHTTP(w, r)

			if w.Code != test.want {
				t.Fatalf("got %d, want %d", w.Code, test.want)
			}
		})
	}
}
