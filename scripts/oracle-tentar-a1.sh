#!/bin/bash
# Tenta criar a instância Always Free ARM (4 OCPU / 24 GB) até a Oracle liberar capacidade.
# Uso: ./tentar-a1.sh [intervalo_em_segundos]   (padrão: 180)

set -u

INTERVALO="${1:-180}"
BASE="$HOME/marcai-oracle"
LOG="$BASE/tentativas.log"

TENANCY=ocid1.tenancy.oc1..aaaaaaaajbr62zbctywsddzuqopgiboeszo65sqqmsupf2x5omb2yphr4ytq
SUBNET=ocid1.subnet.oc1.sa-saopaulo-1.aaaaaaaaaraldmy6ihn54eub557vak77znumr3u6pp7zu3jose64jrs56bea
IMAGE=ocid1.image.oc1.sa-saopaulo-1.aaaaaaaaqqxqqfkhlzjcneto533jgu7ey6nzlzlpt5kuh6cqtbldhy2bu2hq
AD="fBLi:SA-SAOPAULO-1-AD-1"
NOME="marcai-app"
OCPUS=4
MEMORIA=24

oci_cli() {
    docker run --rm \
        -v "$HOME/.oci:$HOME/.oci:ro" \
        -v "$BASE:$BASE:ro" \
        -e "OCI_CLI_CONFIG_FILE=$HOME/.oci/config" \
        -e SUPPRESS_LABEL_WARNING=True \
        ghcr.io/oracle/oci-cli:latest --auth api_key "$@" 2>&1
}

avisar() {
    osascript -e "display notification \"$1\" with title \"Marcaí · Oracle\" sound name \"Glass\"" 2>/dev/null
}

ip_publico() {
    local instancia="$1" vnic
    vnic="$(oci_cli compute instance list-vnics --instance-id "$instancia" \
        --query 'data[0]."public-ip"' --raw-output 2>/dev/null | tr -d '"')"
    echo "$vnic"
}

echo "== iniciado em $(date '+%d/%m %H:%M') · intervalo ${INTERVALO}s · alvo ${OCPUS} OCPU / ${MEMORIA} GB ==" | tee -a "$LOG"

n=0
falhas_seguidas=0

while true; do
    n=$((n + 1))

    saida="$(oci_cli compute instance launch \
        --compartment-id "$TENANCY" \
        --availability-domain "$AD" \
        --display-name "$NOME" \
        --image-id "$IMAGE" \
        --shape VM.Standard.A1.Flex \
        --shape-config "{\"ocpus\":$OCPUS,\"memoryInGBs\":$MEMORIA}" \
        --subnet-id "$SUBNET" \
        --assign-public-ip true \
        --user-data-file "$BASE/cloud-init.yaml" \
        --wait-for-state RUNNING)"

    if grep -q '"lifecycle-state": "RUNNING"' <<<"$saida"; then
        id="$(grep -o '"id": "ocid1.instance[^"]*"' <<<"$saida" | head -1 | cut -d'"' -f4)"
        ip="$(ip_publico "$id")"

        {
            echo "== SUCESSO na tentativa $n, $(date '+%d/%m %H:%M') =="
            echo "instancia=$id"
            echo "ip=$ip"
        } >>"$LOG"

        echo "$ip" > "$BASE/ip-publico.txt"

        echo
        echo "Instância criada. IP público: $ip"
        echo "Conecte com: ssh -i ~/.ssh/marcai_oracle ubuntu@$ip"
        avisar "A1 liberada. IP $ip"
        exit 0
    fi

    if grep -qi "out of host capacity\|out of capacity" <<<"$saida"; then
        falhas_seguidas=0
        printf '%s  tentativa %-5s sem capacidade\n' "$(date '+%d/%m %H:%M')" "$n" >>"$LOG"
    else
        falhas_seguidas=$((falhas_seguidas + 1))
        {
            echo "== erro diferente na tentativa $n ($falhas_seguidas seguidos), $(date '+%d/%m %H:%M') =="
            echo "$saida" | tail -20
        } >>"$LOG"

        if [ "$falhas_seguidas" -ge 5 ]; then
            echo "Cinco erros seguidos que não são de capacidade. Parando — veja $LOG"
            avisar "Parou: erro inesperado repetido"
            exit 1
        fi
    fi

    sleep "$INTERVALO"
done
