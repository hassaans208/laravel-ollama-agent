#!/bin/sh
set -e

ollama serve &
pid=$!

echo "Waiting for Ollama server..."
until ollama list > /dev/null 2>&1; do
    sleep 1
done

model="${OLLAMA_CHAT_MODEL:-qwen2.5:7b}"

if ! ollama list | awk '{print $1}' | grep -qx "$model"; then
    echo "Pulling $model..."
    ollama pull "$model"
fi

wait $pid
