package router

import (
	"encoding/json"
	"net/http"
	"starting-point/pkg/storage"
	"starting-point/pkg/utils"

	"github.com/gorilla/mux"
)

// Route route
type Route struct {
	Name        string
	Method      string
	Pattern     string
	Protected   bool
	HandlerFunc http.HandlerFunc
}

// Routes routes
type Routes []Route

func Router(routes Routes) *mux.Router {
	router := mux.NewRouter().StrictSlash(true)

	if routes == nil {
		routes = GetDefaultRoutes()
	}

	for _, route := range routes {
		if route.Protected {
			router.
				Methods(route.Method, http.MethodOptions).
				Path(route.Pattern).
				Name(route.Name).
				Handler(authorizationHandler(route.HandlerFunc))
		} else {
			router.
				Methods(route.Method, http.MethodOptions).
				Path(route.Pattern).
				Name(route.Name).
				Handler(route.HandlerFunc)
		}
	}

	router.NotFoundHandler = http.HandlerFunc(notFoundHandler)
	router.MethodNotAllowedHandler = http.HandlerFunc(methodNotAllowedHandler)

	return router
}

func authorizationHandler(next http.Handler) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.Method != http.MethodOptions && !isAuthorized(r) {
			w.WriteHeader(http.StatusUnauthorized)
			return
		}

		next.ServeHTTP(w, r)
	})
}

// isAuthorized tells whether the request may start a topology: it needs a valid, unexpired key with a run scope in
// the orchesty-api-key header (or, as before, in Authorization). An instance that has no system key yet accepts
// requests without one, as before; a database error refuses the request.
var isAuthorized = func(r *http.Request) bool {
	key := r.Header.Get(utils.OrchestyApiKey)
	if key == "" {
		key = r.Header.Get("Authorization")
	}

	if key != "" {
		if found, err := storage.Mongo.FindApiKey(key, utils.RunScopes); err == nil && found == key {
			return true
		}
	}

	hasSystemKey, err := storage.Mongo.HasSystemApiKey()

	return err == nil && !hasSystemKey
}

func notFoundHandler(w http.ResponseWriter, _ *http.Request) {
	w.Header().Set("Content-Type", "application/json; charset=utf-8")
	w.WriteHeader(http.StatusNotFound)
}

func methodNotAllowedHandler(w http.ResponseWriter, _ *http.Request) {
	w.Header().Set("Content-Type", "application/json; charset=utf-8")
	w.WriteHeader(http.StatusMethodNotAllowed)
}

func writeResponse(w http.ResponseWriter, content map[string]interface{}) {
	w.Header().Set("Content-Type", "application/json; charset=utf-8")

	_ = json.NewEncoder(w).Encode(content)
}

func writeErrorResponse(w http.ResponseWriter, status int, content string) {
	w.Header().Set("Content-Type", "application/json; charset=utf-8")
	w.WriteHeader(status)

	_ = json.NewEncoder(w).Encode(map[string]interface{}{"message": content})
}
