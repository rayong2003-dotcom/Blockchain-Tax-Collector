// SPDX-License-Identifier: MIT
pragma solidity ^0.8.19;

contract Assignment {
    address payable public admin;

    constructor() {
        admin = payable(msg.sender);
    }

    function payBill() external payable {
        require(msg.value > 0, "No ETH sent");
        admin.transfer(msg.value);
    }

    function refund(address payable _owner) external payable {
        require(msg.value > 0, "No refund value sent");
        _owner.transfer(msg.value);
    }
}
