#!/bin/sh
if [ "${DISPATCH_LOCAL_REDIS:-false}" = true ]; then
    (
        while true; do
            redis-server --bind 127.0.0.1 --port "${REDIS_PORT:-6379}" --protected-mode yes --save "" --appendonly no --maxmemory 64mb
            sleep 3
        done
    ) &
fi

if [ "${BROADCAST_CONNECTION:-}" = reverb ]; then
    (
        while true; do
            php artisan reverb:start --host=127.0.0.1 --port="${REVERB_SERVER_PORT:-8080}" --no-interaction
            sleep 3
        done
    ) &
fi

if [ "${FAST_CONSULTATION_DISPATCH:-false}" = true ]; then
    for queue in lawqik-assignments lawqik-realtime lawqik-deadlines; do
        (
            while true; do
                php artisan queue:work dispatch_redis --queue="$queue" --sleep=0 --tries=3 --timeout=65 --max-time=1800 --no-interaction
                sleep 3
            done
        ) &
    done
fi

# Isolate new marketplace work from the existing default queue.
for queue in lawqik-assignments lawqik-delivery; do
    (
        while true; do
            php artisan queue:work --queue="$queue" --sleep=2 --tries=3 --timeout=65 --max-time=1800
            sleep 3
        done
    ) &
done
while true; do
    php artisan operations:tick
    sleep 20
done
