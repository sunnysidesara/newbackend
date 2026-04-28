import { NextResponse } from "next/server";

const MARKETAUX_API_KEY = "zTUT2mLNqkZNneoAeRTKA2nfFz4NsTQ0ewJx4bnp";

// Business-focused keywords to include
const BUSINESS_KEYWORDS = [
    "startup",
    "business",
    "entrepreneur",
    "venture capital",
    "funding",
    "investment",
    "company",
    "founder",
    "innovation",
    "technology",
    "software",
    "saas",
    "ecommerce",
    "marketplace",
    "small business",
    "growing",
    "expansion",
    "launch",
    "product",
    "service",
    "enterprise",
    "b2b",
    "b2c",
    "platform",
    "digital",
    "entrepreneurship",
    "business strategy",
    "market opportunity",
    "revenue",
    "growth",
    "acquisition",
    "merger",
];

// Keywords to exclude (stock trading, crypto, speculation)
const EXCLUDE_KEYWORDS = [
    "stock",
    "crypto",
    "bitcoin",
    "ethereum",
    "dogecoin",
    "trade",
    "trading",
    "investor",
    "share price",
    "nasdaq",
    "nyse",
    "sell",
    "buy",
    "price target",
    "analyst",
    "upgrade",
    "downgrade",
    "dividend",
    "yield",
    "portfolio",
    "etf",
    "index fund",
    "robotaxi",
    "fsd",
    "tesla stock",
    "tsla",
    "stock market",
    "hedge fund",
    "short seller",
    "bullish",
    "bearish",
    "price prediction",
    "market report",
    "flow focus",
];

export async function GET(request: Request) {
    const { searchParams } = new URL(request.url);
    const category = searchParams.get("category") || "business";

    // Try different business-focused queries
    const queries = [
        "startup business innovation",
        "entrepreneur venture capital",
        "technology company news",
        "business growth strategy",
        "small business success",
        "startup funding round",
    ];

    const randomQuery = queries[Math.floor(Math.random() * queries.length)];

    // Fetch from MarketAux API
    const url = `https://api.marketaux.com/v1/news/all?search=${encodeURIComponent(randomQuery)}&language=en&limit=50&api_token=${MARKETAUX_API_KEY}`;

    try {
        const response = await fetch(url);
        const data = await response.json();

        if (!response.ok) {
            throw new Error(data.message || "Failed to fetch news");
        }

        if (data.data && data.data.length > 0) {
            // Filter articles to exclude stock/crypto content
            const filteredArticles = data.data.filter((article: any) => {
                const title = (article.title || "").toLowerCase();
                const description = (
                    article.description ||
                    article.snippet ||
                    ""
                ).toLowerCase();
                const content = (title + " " + description).toLowerCase();

                // Check for excluded keywords
                const hasExcluded = EXCLUDE_KEYWORDS.some((keyword) =>
                    content.includes(keyword.toLowerCase()),
                );

                // Check for business keywords
                const hasBusinessKeyword = BUSINESS_KEYWORDS.some((keyword) =>
                    content.includes(keyword.toLowerCase()),
                );

                // Include only if it has business keywords and no exclusion keywords
                return (
                    !hasExcluded &&
                    (hasBusinessKeyword || BUSINESS_KEYWORDS.length === 0)
                );
            });

            // Return filtered articles or empty array if none match
            return NextResponse.json({
                articles: filteredArticles.slice(0, 30),
                total: filteredArticles.length,
            });
        }

        return NextResponse.json({ articles: [], total: 0 });
    } catch (error) {
        console.error("MarketAux API Error:", error);
        return NextResponse.json(
            { error: "Failed to fetch news", articles: [] },
            { status: 500 },
        );
    }
}
