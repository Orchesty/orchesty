package server

import (
	"crypto/subtle"
	"net/http"

	"github.com/gin-gonic/gin"
	"topology-generator/pkg/services"
)

// ApiKeyHeader carries the instance's system key (ORCHESTY_API_KEY) on every call from the backend
const ApiKeyHeader = "orchesty-api-key"

func apiVersion(major string, minor string) gin.HandlerFunc {
	return func(c *gin.Context) {
		c.Header("X-Major-Version", major)
		c.Header("X-Minor-Version", minor)
		c.Next()
	}
}

// apiKeyAuth lets through only requests with the instance's system key. The key is read on every request, so a
// rotated key works at once. An instance without any system key stays open, so installations without
// ORCHESTY_API_KEY keep working
func apiKeyAuth(apiKeys services.ApiKeySvc) gin.HandlerFunc {
	return func(c *gin.Context) {
		if apiKeys == nil {
			abortWith(c, http.StatusInternalServerError, "INTERNAL_SERVER_ERROR", "API key check is not configured.")

			return
		}

		key, err := apiKeys.SystemApiKey()
		if err != nil {
			logContext().Error(err)
			abortWith(c, http.StatusInternalServerError, "INTERNAL_SERVER_ERROR", "API key check failed.")

			return
		}

		if key == "" {
			logContext().Warn("No system API token found, so the topology API accepts requests without a key.")
			c.Next()

			return
		}

		if subtle.ConstantTimeCompare([]byte(c.GetHeader(ApiKeyHeader)), []byte(key)) != 1 {
			abortWith(c, http.StatusUnauthorized, "UNAUTHORIZED", "Missing or invalid orchesty-api-key header.")

			return
		}

		c.Next()
	}
}

func abortWith(c *gin.Context, code int, status string, description string) {
	c.AbortWithStatusJSON(code, gin.H{
		"code":            status,
		"codeDescription": description,
		"details":         "",
		"debugDetails":    "",
	})
}
