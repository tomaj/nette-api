import createClient from "openapi-fetch";
import type { paths } from "./generated/schema.js";

// the spec says servers[0].url is https://api.example.com, the smoke test calls the API started by e2e.sh
const baseUrl = process.env.API_URL ?? "http://127.0.0.1:8102";
const client = createClient<paths>({ baseUrl });

const list = await client.GET("/api/v1/books", { params: { query: { since: "1980" } } });
if (list.data === undefined || list.data.books.length !== 1 || list.data.books[0].title !== "Neuromancer") {
  throw new Error(`GET /api/v1/books returned ${JSON.stringify(list.data ?? list.error)}`);
}
console.log("ok: typescript client lists the books published since 1980:", list.data.books[0].title);

const created = await client.POST("/api/v1/books", {
  body: { title: "Foundation", year: 1951 },
  headers: { Authorization: "Bearer secret-token" },
});
if (created.response.status !== 201) {
  throw new Error(`POST /api/v1/books answered ${created.response.status}`);
}
console.log("ok: typescript client adds a book with the bearer token, status", created.response.status);
