#!/bin/sh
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
