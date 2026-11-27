const API_URL = "http://127.0.0.1:8000/api";

export async function apiRequest(endpoint, options = {}) {
  const response = await fetch(`${API_URL}${endpoint}`, {
    ...options,
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      ...options.headers,
    },
  });

  const result = await response.json();

  if (!response.ok) {
    const message =
      result.message ||
      Object.values(result.errors || {})
        .flat()
        .join("\n") ||
      "Terjadi kesalahan pada server.";

    throw new Error(message);
  }

  return result;
}
