import tailwindcss from "@tailwindcss/vite";
import laravel from "laravel-vite-plugin";
import { google } from "laravel-vite-plugin/fonts";
import { defineConfig } from "vite";

export default defineConfig({
    plugins: [
        laravel({
            input: ["resources/css/app.css", "resources/js/echo.js"],
            refresh: true,
            fonts: [
                google("Trykker", { weights: [400] }),
                google("Overpass", { weights: [400, 500, 600, 700] }),
            ],
        }),
        tailwindcss(),
    ],
});
