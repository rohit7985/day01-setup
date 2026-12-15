from ai_starter.config import get_settings


def main() -> None:
    settings = get_settings()
    print(settings)


if __name__ == "__main__":
    main()