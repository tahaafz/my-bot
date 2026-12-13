// Standalone HTTPS endpoint compatible with the bot's nginx secure_link URLs.
package main

import (
	"crypto/md5"
	"crypto/rand"
	"crypto/subtle"
	"crypto/tls"
	"encoding/base64"
	"io"
	"log"
	"net"
	"net/http"
	"os"
	"path/filepath"
	"strconv"
	"strings"
	"sync"
	"time"
)

type limiter struct {
	sync.Mutex
	reset time.Time
	hits  map[string]int
}

func (l *limiter) allow(addr string) bool {
	ip, _, err := net.SplitHostPort(addr)
	if err != nil {
		return false
	}
	l.Lock()
	defer l.Unlock()
	if time.Now().After(l.reset) {
		l.reset = time.Now().Add(10 * time.Second)
		l.hits = make(map[string]int)
	}
	if len(l.hits) >= 4096 || l.hits[ip] >= 24 {
		return false
	}
	l.hits[ip]++
	return true
}

func main() {
	creds := os.Getenv("CREDENTIALS_DIRECTORY")
	secret, err := os.ReadFile(filepath.Join(creds, "secret"))
	if err != nil {
		log.Fatal(err)
	}
	key := strings.TrimSpace(string(secret))
	origin := os.Getenv("BOT_ORIGIN")
	listen := os.Getenv("LISTEN")
	if len(key) < 32 || !strings.HasPrefix(origin, "https://") || listen == "" {
		log.Fatal("invalid configuration")
	}
	payload := make([]byte, 1<<20)
	if _, err := rand.Read(payload); err != nil {
		log.Fatal(err)
	}
	var limits limiter
	slots := make(chan struct{}, 4)
	handler := http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Access-Control-Allow-Origin", origin)
		w.Header().Set("Cache-Control", "no-store")
		if !limits.allow(r.RemoteAddr) {
			w.WriteHeader(429)
			return
		}
		q := r.URL.Query()
		e := q.Get("e")
		exp, err := strconv.ParseInt(e, 10, 64)
		hash := md5.Sum([]byte(e + r.URL.Path + " " + key))
		sig := base64.RawURLEncoding.EncodeToString(hash[:])
		if err != nil || subtle.ConstantTimeCompare([]byte(sig), []byte(q.Get("s"))) != 1 {
			w.WriteHeader(403)
			return
		}
		if exp < time.Now().Unix() {
			w.WriteHeader(410)
			return
		}
		switch r.URL.Path {
		case "/ping":
			if r.Method != "GET" {
				w.WriteHeader(405)
				return
			}
			w.WriteHeader(204)
		case "/dl", "/ul":
			select {
			case slots <- struct{}{}:
				defer func() { <-slots }()
			default:
				w.WriteHeader(503)
				return
			}
			if r.URL.Path == "/dl" {
				if r.Method != "GET" {
					w.WriteHeader(405)
					return
				}
				w.Header().Set("Content-Type", "application/octet-stream")
				w.Header().Set("Content-Length", strconv.Itoa(len(payload)))
				w.Write(payload)
				return
			}
			if r.Method != "POST" {
				w.WriteHeader(405)
				return
			}
			if r.ContentLength > 262144 {
				w.WriteHeader(413)
				return
			}
			n, err := io.Copy(io.Discard, http.MaxBytesReader(w, r.Body, 262144))
			if err != nil || n != 262144 {
				w.WriteHeader(400)
				return
			}
			w.WriteHeader(204)
		default:
			w.WriteHeader(404)
		}
	})
	server := http.Server{Addr: listen, Handler: handler, ReadHeaderTimeout: 4 * time.Second, ReadTimeout: 9 * time.Second,
		WriteTimeout: 12 * time.Second, IdleTimeout: 15 * time.Second, MaxHeaderBytes: 8192,
		TLSConfig: &tls.Config{MinVersion: tls.VersionTLS12}}
	log.Fatal(server.ListenAndServeTLS(filepath.Join(creds, "cert"), filepath.Join(creds, "key")))
}
